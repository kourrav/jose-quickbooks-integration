<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\QuickBooksService;
use App\Models\QuickBooksToken;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class QuickBooksController extends Controller
{
    protected $quickBooksService;

    public function __construct(QuickBooksService $quickBooksService)
    {
        $this->quickBooksService = $quickBooksService;
    }

    /**
     * Show QuickBooks connection page
     */
    public function index()
    {
        try {
            $token = QuickBooksToken::getActiveConnection();
            return view('quickbooks.index', compact('token'));
        } catch (\Exception $e) {
            Log::error('QuickBooks Index Error: ' . $e->getMessage());
            return view('quickbooks.index', ['token' => null])
                ->with('error', 'Unable to load QuickBooks connection. Please try again.');
        }
    }

    /**
     * Show connection setup form
     */
    public function connect()
    {
        $token = QuickBooksToken::getActiveConnection();
        return view('quickbooks.connect', compact('token'));
    }

    /**
     * Store client credentials and redirect to QuickBooks authorization
     */
    public function storeCredentials(Request $request)
    {
        $request->validate([
            'client_id' => 'required|string',
            'client_secret' => 'required|string',
            'environment' => 'required|in:sandbox,production',
        ]);

        try {
            // Delete any existing tokens
            QuickBooksToken::where('is_connected', true)->update(['is_connected' => false]);

            // Create or update token record with credentials
            $token = QuickBooksToken::firstOrCreate(
                ['client_id' => $request->client_id],
                [
                    'client_secret' => $request->client_secret,
                    'environment' => $request->environment,
                ]
            );

            $token->update([
                'client_secret' => $request->client_secret,
                'environment' => $request->environment,
            ]);

            // Get authorization URL
            $redirectUri = route('quickbooks.callback');
            $authUrl = QuickBooksService::getAuthorizationUrl(
                $request->client_id,
                $request->client_secret,
                $redirectUri,
                $request->environment
            );

            // Store credentials in session temporarily
            Session::put('qb_client_id', $request->client_id);
            Session::put('qb_client_secret', $request->client_secret);
            Session::put('qb_environment', $request->environment);

            return redirect($authUrl);
        } catch (\Exception $e) {
            Log::error('QuickBooks Connection Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            $errorMessage = 'Unable to connect to QuickBooks. Please check your credentials and try again.';
            if (str_contains($e->getMessage(), 'authorization') || str_contains($e->getMessage(), 'OAuth')) {
                $errorMessage = 'QuickBooks authorization failed. Please check your Client ID and Client Secret.';
            }
            return redirect()->back()->with('error', $errorMessage)->withInput();
        }
    }

    /**
     * Handle QuickBooks OAuth callback
     */
    public function callback(Request $request)
    {
        try {
            $authCode = $request->get('code');
            $realmId = $request->get('realmId');

            if (!$authCode || !$realmId) {
                return redirect()->route('quickbooks.connect')->with('error', 'Authorization failed. Please try again.');
            }

            $clientId = Session::get('qb_client_id');
            $clientSecret = Session::get('qb_client_secret');
            $environment = Session::get('qb_environment', 'sandbox');

            if (!$clientId || !$clientSecret) {
                return redirect()->route('quickbooks.connect')->with('error', 'Session expired. Please try again.');
            }

            // Exchange code for tokens
            $tokens = QuickBooksService::exchangeCodeForTokens(
                $clientId,
                $clientSecret,
                route('quickbooks.callback'),
                $authCode,
                $realmId,
                $environment
            );

            Log::info('QuickBooks Token Exchange Successful', [
                'client_id' => $clientId,
                'realm_id' => $realmId,
                'has_access_token' => !empty($tokens['access_token']),
                'has_refresh_token' => !empty($tokens['refresh_token']),
            ]);

            // Find or create token record
            $token = QuickBooksToken::where('client_id', $clientId)->first();
            
            if ($token) {
                // Update existing token
                $token->update([
                    'realm_id' => $tokens['realm_id'],
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'access_token_expires_at' => $tokens['access_token_expires_at'],
                    'refresh_token_expires_at' => $tokens['refresh_token_expires_at'],
                    'is_connected' => true,
                ]);
                Log::info('QuickBooks Token Updated', ['token_id' => $token->id]);
            } else {
                // Create new token record
                $token = QuickBooksToken::create([
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'realm_id' => $tokens['realm_id'],
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'access_token_expires_at' => $tokens['access_token_expires_at'],
                    'refresh_token_expires_at' => $tokens['refresh_token_expires_at'],
                    'environment' => $environment,
                    'is_connected' => true,
                ]);
                Log::info('QuickBooks Token Created', ['token_id' => $token->id]);
            }

            // Verify token was saved
            if (!$token || !$token->is_connected) {
                Log::error('QuickBooks Token Save Failed', [
                    'token_exists' => $token ? true : false,
                    'is_connected' => $token ? $token->is_connected : false,
                ]);
                throw new \Exception('Failed to save QuickBooks connection. Please try again.');
            }

            // Clear session
            Session::forget(['qb_client_id', 'qb_client_secret', 'qb_environment']);

            return redirect()->route('quickbooks.index')->with('success', 'QuickBooks connected successfully!');
        } catch (\Exception $e) {
            Log::error('QuickBooks Callback Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            $errorMessage = 'Unable to complete QuickBooks connection. Please try again.';
            if (str_contains($e->getMessage(), 'token') || str_contains($e->getMessage(), 'expired')) {
                $errorMessage = 'Connection session expired. Please try connecting again.';
            }
            return redirect()->route('quickbooks.connect')->with('error', $errorMessage);
        }
    }

    /**
     * Show vendor bill creation form
     */
    public function createVendorBill()
    {
        $token = QuickBooksToken::getActiveConnection();
        
        if (!$token || !$token->is_connected) {
            return redirect()->route('quickbooks.connect')->with('error', 'Please connect QuickBooks first.');
        }

        try {
            $accounts = $this->quickBooksService->getAccounts('Expense');
            return view('quickbooks.create-vendor-bill', compact('accounts', 'token'));
        } catch (\Exception $e) {
            Log::error('Create Vendor Bill Form Error: ' . $e->getMessage());
            $errorMessage = 'Unable to load expense accounts. Please try again.';
            if (str_contains($e->getMessage(), 'not connected') || str_contains($e->getMessage(), 'token')) {
                $errorMessage = 'QuickBooks connection issue. Please reconnect your account.';
            }
            return redirect()->route('quickbooks.index')->with('error', $errorMessage);
        }
    }

    /**
     * Store vendor bill to QuickBooks
     */
    public function storeVendorBill(Request $request)
    {
        $request->validate([
            'vendor_name' => 'required|string|max:255',
            'vendor_email' => 'nullable|email',
            'bill_date' => 'required|date',
            'due_date' => 'nullable|date',
            'doc_number' => 'nullable|string|max:255',
            'line_items' => 'required|array|min:1',
            'line_items.*.description' => 'required|string',
            'line_items.*.amount' => 'required|numeric|min:0',
            'line_items.*.account_id' => 'required|string',
        ]);

        try {
            $vendorData = [
                'vendor_name' => $request->vendor_name,
                'vendor_email' => $request->vendor_email,
                'bill_date' => $request->bill_date,
                'due_date' => $request->due_date,
                'doc_number' => $request->doc_number,
                'line_items' => $request->line_items,
            ];

            $result = $this->quickBooksService->createVendorBill($vendorData);

            if ($result['success']) {
                return redirect()->route('quickbooks.index')->with('success', 'Vendor bill created successfully in QuickBooks! Bill ID: ' . $result['bill_id']);
            }

            return redirect()->back()->with('error', 'Failed to create vendor bill.');
        } catch (\Exception $e) {
            Log::error('Create Vendor Bill Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            $errorMessage = 'Unable to create vendor bill in QuickBooks. Please check the information and try again.';
            if (str_contains($e->getMessage(), 'not connected') || str_contains($e->getMessage(), 'token')) {
                $errorMessage = 'QuickBooks connection issue. Please reconnect your account.';
            } elseif (str_contains($e->getMessage(), 'vendor') || str_contains($e->getMessage(), 'Vendor')) {
                $errorMessage = 'Unable to create or find vendor. Please check vendor information.';
            }
            return redirect()->back()->with('error', $errorMessage)->withInput();
        }
    }

    /**
     * Show list of vendor bills
     */
    public function vendorBills()
    {
        $token = QuickBooksToken::getActiveConnection();
        
        if (!$token || !$token->is_connected) {
            return redirect()->route('quickbooks.connect')->with('error', 'Please connect QuickBooks first.');
        }

        try {
            $bills = $this->quickBooksService->getVendorBills(100, 0);
            return view('quickbooks.vendor-bills', compact('bills', 'token'));
        } catch (\Exception $e) {
            Log::error('Get Vendor Bills Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            $errorMessage = 'Unable to load vendor bills from QuickBooks. Please try again.';
            if (str_contains($e->getMessage(), 'not connected') || str_contains($e->getMessage(), 'token')) {
                $errorMessage = 'QuickBooks connection issue. Please reconnect your account.';
            }
            return redirect()->route('quickbooks.index')->with('error', $errorMessage);
        }
    }

    /**
     * Cron endpoint to refresh QuickBooks tokens
     * Access: /quickbooks/cron/refresh-token?token=YOUR_SECRET_TOKEN
     */
    public function cronRefreshToken(Request $request)
    {
        // Force JSON response for this endpoint
        $request->headers->set('Accept', 'application/json');
        
        try {
            // Get secret token from environment or use default
            $secretToken = env('QUICKBOOKS_CRON_TOKEN', 'your-secret-token-here-change-this');
            
            // Verify token
            $providedToken = $request->get('token');
            
            if (empty($providedToken) || $providedToken !== $secretToken) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Invalid token.',
                    'timestamp' => now()->toDateTimeString()
                ], 401)->header('Content-Type', 'application/json');
            }
            $tokens = \App\Models\QuickBooksToken::where('is_connected', true)->get();

            if ($tokens->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'message' => 'No active QuickBooks connections found.',
                    'refreshed' => 0,
                    'failed' => 0,
                    'timestamp' => now()->toDateTimeString()
                ]);
            }

            $refreshed = 0;
            $failed = 0;
            $details = [];

            foreach ($tokens as $token) {
                try {
                    // Check if token needs refresh (expires in less than 30 minutes)
                    if ($token->access_token_expires_at && 
                        $token->access_token_expires_at->isBefore(now()->addMinutes(30))) {
                        
                        $service = new \App\Services\QuickBooksService();
                        $service->refreshAccessToken();

                        $refreshed++;
                        $details[] = [
                            'realm_id' => $token->realm_id,
                            'status' => 'refreshed',
                            'message' => 'Token refreshed successfully'
                        ];
                    } else {
                        $details[] = [
                            'realm_id' => $token->realm_id,
                            'status' => 'valid',
                            'message' => 'Token is still valid'
                        ];
                    }
                } catch (\Exception $e) {
                    $failed++;
                    Log::error("Cron token refresh failed for Realm ID: {$token->realm_id}", [
                        'error' => $e->getMessage()
                    ]);
                    $details[] = [
                        'realm_id' => $token->realm_id,
                        'status' => 'failed',
                        'message' => $e->getMessage()
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'message' => "Token refresh completed. {$refreshed} refreshed, {$failed} failed.",
                'refreshed' => $refreshed,
                'failed' => $failed,
                'total' => $tokens->count(),
                'details' => $details,
                'timestamp' => now()->toDateTimeString()
            ])->header('Content-Type', 'application/json');

        } catch (\Exception $e) {
            Log::error('Cron Refresh Token Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => app()->environment('production') 
                    ? 'Error refreshing tokens. Please check logs for details.' 
                    : 'Error refreshing tokens: ' . $e->getMessage(),
                'timestamp' => now()->toDateTimeString()
            ], 500)->header('Content-Type', 'application/json');
        }
    }

    /**
     * Disconnect QuickBooks
     */
    public function disconnect()
    {
        try {
            $this->quickBooksService->disconnect();
            return redirect()->route('quickbooks.index')->with('success', 'QuickBooks disconnected successfully.');
        } catch (\Exception $e) {
            Log::error('Disconnect Error: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Unable to disconnect QuickBooks. Please try again.');
        }
    }
}

