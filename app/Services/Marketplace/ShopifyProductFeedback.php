<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** One full, verified publication scan. Never use the separate retail store grant. */
final class ShopifyProductFeedback
{
    public const SUBMIT = 'mutation MMProductFeedback($input:[ProductResourceFeedbackInput!]!) { bulkProductResourceFeedbackCreate(feedbackInput:$input) { feedback { productId state } userErrors { field } } }';

    private const MESSAGES = [
        'price' => 'Check each variant price. Use a USD amount with at most two decimal places.',
        'stock' => 'No variant is available for sale. Check inventory and availability in Shopify.',
    ];

    private array $issues = [];

    private array $original;

    private function __construct(private Operation $installation)
    {
        $this->original = $installation->payload['product_feedback'] ?? [];
    }

    public static function forPublication(Operation $installation, array $settings, array $grant): ?self
    {
        if (($settings['direct'] ?? false) !== true || ($settings['app_id'] ?? null) !== 'gid://shopify/App/461063225345'
            || data_get($grant, 'app.id') !== $settings['app_id']
            || ! in_array('write_resource_feedbacks', array_column($grant['accessScopes'] ?? [], 'handle'), true)
            || ! preg_match('~^gid://shopify/Channel/[1-9][0-9]*$~D', $settings['channel_gid'] ?? '')
            || ($installation->payload['channel_gid'] ?? null) !== $settings['channel_gid']) {
            return null;
        }

        return new self($installation);
    }

    /** Only evaluate a product once every page of its published variants is known. */
    public function assess(string $productId, ?string $version, bool $available, bool $badPrice): void
    {
        abort_unless(preg_match('~^gid://shopify/Product/([1-9][0-9]*)$~D', $productId, $match) && filled($version), 503);
        $id = $match[1];
        $prior = $this->original[$id] ?? null;
        $reason = $badPrice ? 'price' : ($available ? null : 'stock');
        if (! $reason && ! $prior) {
            return;
        }
        $pending = ! $prior || $prior['pending'] || $prior['version'] !== $version || $prior['reason'] !== $reason;
        $this->issues[$id] = compact('version', 'reason', 'pending');
    }

    public static function panel(Operation $installation): array
    {
        $issues = $installation->payload['product_feedback'] ?? [];
        $open = array_filter($issues, fn ($issue) => isset(self::MESSAGES[$issue['reason']]));

        return [
            'publishingIssueCount' => count($open),
            'publishingIssues' => array_map(fn ($issue) => self::MESSAGES[$issue['reason']], array_slice($open, 0, 5, true)),
            'feedbackPending' => in_array(true, array_column($issues, 'pending'), true),
        ];
    }

    private function current(?Operation $row): bool
    {
        if (! $row || $row->kind !== 'mm_direct_store_install' || $row->status !== 'connected' || $row->subject_id !== $this->installation->subject_id) {
            return false;
        }
        foreach (['domain', 'installed_at', 'publication_gid', 'channel_gid'] as $field) {
            if (($row->payload[$field] ?? null) !== $this->installation->payload[$field]) {
                return false;
            }
        }

        return true;
    }

    public function publish(MarketplaceHostedShopify $api): void
    {
        if ($this->issues === $this->original && ! in_array(true, array_column($this->original, 'pending'), true)) {
            return;
        }

        $domain = $this->installation->payload['domain'];
        $pending = array_filter($this->issues, fn ($issue) => $issue['pending']);
        foreach (array_chunk($pending, 50, true) as $batch) {
            try {
                // Re-check the approved maker and installation after the potentially long catalog read.
                $settings = $api->settings($domain);
                if (! ($settings['enabled'] ?? false) || ($settings['installation_id'] ?? null) !== $this->installation->id
                    || ! $this->current(Operation::find($this->installation->id))) {
                    return;
                }
                $input = [];
                foreach ($batch as $id => $issue) {
                    $input[] = [
                        'channelId' => $settings['channel_gid'], 'productId' => 'gid://shopify/Product/'.$id,
                        'productUpdatedAt' => $issue['version'], 'feedbackGeneratedAt' => now()->toIso8601ZuluString('millisecond'),
                        'state' => $issue['reason'] ? 'REQUIRES_ACTION' : 'ACCEPTED',
                        'messages' => $issue['reason'] ? [self::MESSAGES[$issue['reason']]] : [],
                    ];
                }
                $data = $api->graph($domain, $settings, self::SUBMIT, compact('input'));
            } catch (ConnectionException|HttpExceptionInterface) {
                // Leave unconfirmed feedback pending for the next scheduled sync.
                break;
            }

            $result = $data['bulkProductResourceFeedbackCreate'] ?? [];
            // Partial responses confirm only the products returned with the requested state.
            $states = array_column($result['feedback'] ?? [], 'state', 'productId');
            foreach ($batch as $id => $issue) {
                $state = $states['gid://shopify/Product/'.$id] ?? null;
                if ($issue['reason'] && $state === 'REQUIRES_ACTION') {
                    $this->issues[$id]['pending'] = false;
                } elseif (! $issue['reason'] && $state === 'ACCEPTED') {
                    unset($this->issues[$id]);
                }
            }
        }
        if ($this->issues !== $this->original) {
            DB::transaction(function (): void {
                $row = Operation::lockForUpdate()->find($this->installation->id);
                if ($this->current($row)) {
                    $row->update(['payload' => [...$row->payload, 'product_feedback' => $this->issues]]);
                }
            });
        }
    }
}
