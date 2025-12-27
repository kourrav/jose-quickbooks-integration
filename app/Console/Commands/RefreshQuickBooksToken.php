<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\QuickBooksService;
use App\Models\QuickBooksToken;
use Illuminate\Support\Facades\Log;

class RefreshQuickBooksToken extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'quickbooks:refresh-token';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically refresh QuickBooks access tokens that are about to expire';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Checking QuickBooks tokens...');

        $tokens = QuickBooksToken::where('is_connected', true)->get();

        if ($tokens->isEmpty()) {
            $this->info('No active QuickBooks connections found.');
            return Command::SUCCESS;
        }

        $refreshed = 0;
        $failed = 0;

        foreach ($tokens as $token) {
            try {
                // Check if token needs refresh (expires in less than 30 minutes)
                if ($token->access_token_expires_at && 
                    $token->access_token_expires_at->isBefore(now()->addMinutes(30))) {
                    
                    $this->info("Refreshing token for Realm ID: {$token->realm_id}");

                    $service = new QuickBooksService();
                    $service->refreshAccessToken();

                    $refreshed++;
                    $this->info("✓ Token refreshed successfully for Realm ID: {$token->realm_id}");
                } else {
                    $this->line("Token for Realm ID: {$token->realm_id} is still valid.");
                }
            } catch (\Exception $e) {
                $failed++;
                $this->error("✗ Failed to refresh token for Realm ID: {$token->realm_id} - {$e->getMessage()}");
                Log::error("Scheduled token refresh failed for Realm ID: {$token->realm_id}", [
                    'error' => $e->getMessage()
                ]);
            }
        }

        $this->info("\nSummary: {$refreshed} tokens refreshed, {$failed} failed.");
        
        return Command::SUCCESS;
    }
}

