<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Marketplace\StudioPickupDraft;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class StageStudioPickup extends Command
{
    protected $signature = 'marketplace:stage-studio-pickup {maker : Approved maker slug} {listing : Pending listing slug}
        {pickup : Existing studio pickup ID} {--owner= : Verified operator and maker workspace manager ID}
        {--apply= : Confirmation from a matching preview}';

    protected $description = 'Preview or stage one reviewed, Shopify-backed pickup draft with checkout closed';

    public function handle(StudioPickupDraft $draft): int
    {
        foreach ([$this->option('owner'), $this->argument('pickup')] as $id) {
            if ((int) $id < 1 || (string) (int) $id !== (string) $id) {
                $this->error('Enter the operator and studio pickup IDs.');

                return self::INVALID;
            }
        }

        try {
            $result = $draft->stage(User::findOrFail($this->option('owner')), $this->argument('maker'),
                $this->argument('listing'), (int) $this->argument('pickup'), $this->option('apply'));
        } catch (ModelNotFoundException|ConnectionException|ValidationException|HttpExceptionInterface $error) {
            $this->error($error instanceof HttpExceptionInterface && $error->getMessage()
                ? $error->getMessage() : 'Could not verify the operator, studio or inventory source. Nothing changed.');

            return self::FAILURE;
        }

        $this->info("{$result['status']} | listing {$result['listing']} revision {$result['revision']} | {$result['title']} {$result['price']} | {$result['address']}");
        if (isset($result['confirm'])) {
            $this->line("Review this draft, then repeat the command with --apply={$result['confirm']} to stage pickup only.");
        }
        $this->line('The listing stays pending. Checkout stays closed. No inventory moved.');

        return self::SUCCESS;
    }
}
