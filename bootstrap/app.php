<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Throwable;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Handle QuickBooks related exceptions
        $exceptions->render(function (Throwable $e, $request) {
            // Check if this is a JSON endpoint (cron endpoint or API)
            $isJsonEndpoint = $request->expectsJson() || 
                              $request->is('quickbooks/cron/*') ||
                              $request->is('api/*') ||
                              $request->wantsJson();
            
            // Handle QuickBooks related exceptions
            if (str_contains($e->getMessage(), 'QuickBooks') || 
                str_contains($e->getMessage(), 'token') ||
                str_contains($e->getMessage(), 'OAuth') ||
                str_contains($e->getMessage(), 'refresh token')) {
                
                \Illuminate\Support\Facades\Log::error('QuickBooks Error: ' . $e->getMessage(), [
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);

                // Get user-friendly message
                $errorMessage = $e->getMessage();
                
                // Map technical errors to user-friendly messages
                if (str_contains($errorMessage, 'QuickBooks is not connected')) {
                    $errorMessage = 'QuickBooks is not connected. Please connect your account first.';
                } elseif (str_contains($errorMessage, 'refresh token has expired')) {
                    $errorMessage = 'Your QuickBooks connection has expired. Please reconnect your account.';
                } elseif (str_contains($errorMessage, 'Failed to refresh token')) {
                    $errorMessage = 'Unable to refresh QuickBooks connection. Please try reconnecting.';
                } elseif (str_contains($errorMessage, 'Unauthorized')) {
                    $errorMessage = 'QuickBooks authorization failed. Please check your credentials.';
                } elseif (str_contains($errorMessage, 'Connection failed')) {
                    $errorMessage = 'Unable to connect to QuickBooks. Please try again.';
                } elseif (app()->environment('production')) {
                    $errorMessage = 'An error occurred while processing your request. Please try again or contact support if the problem persists.';
                }

                // Always return JSON for JSON endpoints
                if ($isJsonEndpoint) {
                    return response()->json([
                        'success' => false,
                        'message' => $errorMessage,
                        'timestamp' => now()->toDateTimeString()
                    ], 500);
                }

                // For web requests, redirect with error message
                if ($request->is('quickbooks/*')) {
                    return redirect()->back()->with('error', $errorMessage)->withInput();
                }
            }
            
            // For any other exception on JSON endpoints, return JSON
            if ($isJsonEndpoint) {
                \Illuminate\Support\Facades\Log::error('Error: ' . $e->getMessage(), [
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => app()->environment('production') 
                        ? 'An error occurred while processing your request.' 
                        : $e->getMessage(),
                    'timestamp' => now()->toDateTimeString()
                ], 500);
            }
        });
    })->create();
