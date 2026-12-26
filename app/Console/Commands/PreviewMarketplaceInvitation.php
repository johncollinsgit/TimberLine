<?php

namespace App\Console\Commands;

use App\Mail\MarketplaceSignupInvitation;
use App\Models\Marketplace\Identity;
use App\Services\Marketplace\MarketplaceBrand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

final class PreviewMarketplaceInvitation extends Command
{
    protected $signature = 'marketplace:invitation-preview {role : maker or organizer}
        {--send-test : Send one test to an active marketplace account after confirmation}';

    protected $description = 'Preview a role invitation without creating an account, listing or login link';

    public function handle(): int
    {
        if (! config('marketplace.enabled') || ! config('marketplace.host')
            || (app()->isProduction() && ! MarketplaceBrand::live())) {
            $this->error('Check the marketplace host and active brand.');

            return self::FAILURE;
        }
        try {
            $mail = new MarketplaceSignupInvitation($this->argument('role'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $content = $mail->content();
        $this->info($mail->envelope()->subject);
        $this->line(view($content->text, $content->with)->render());
        if (! $this->option('send-test')) {
            return self::SUCCESS;
        }
        if (! $this->input->isInteractive() || ! config('marketplace-mail.signin_from_address')) {
            $this->error('A test needs the marketplace sender and an interactive confirmation.');

            return self::FAILURE;
        }

        $email = trim((string) $this->ask('Your test inbox'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! Identity::where('email', $email)->where('active', true)->exists()) {
            $this->error('Use one active marketplace test account.');

            return self::INVALID;
        }
        if (! $this->confirm('Send one invitation to '.$email.'?')) {
            $this->line('No email sent.');

            return self::SUCCESS;
        }
        try {
            $sent = Mail::to($email)->send($mail);
        } catch (Throwable) {
            $sent = null;
        }
        if (! $sent) {
            $this->error('Delivery is uncertain. Check the inbox and delivery log before retrying.');

            return self::FAILURE;
        }
        $this->info('Mailer accepted the invitation. Check the inbox for delivery.');

        return self::SUCCESS;
    }
}
