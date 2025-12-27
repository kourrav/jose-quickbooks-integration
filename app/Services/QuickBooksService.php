<?php

namespace App\Services;

use App\Models\QuickBooksToken;
use App\Models\Vendor;
use QuickBooksOnline\API\DataService\DataService;
use QuickBooksOnline\API\Core\OAuth\OAuth2\OAuth2LoginHelper;
use QuickBooksOnline\API\Exception\SdkException;
use QuickBooksOnline\API\Exception\ServiceException;
use Illuminate\Support\Facades\Log;

class QuickBooksService
{
    protected $dataService;
    protected $token;

    public function __construct()
    {
        try {
            $this->token = QuickBooksToken::getActiveConnection();
            if ($this->token) {
                // Only check token refresh, don't throw exception in constructor
                // This allows the service to be created even if token needs refresh
                try {
                    $this->checkAndRefreshToken();
                } catch (\Exception $e) {
                    // Log but don't throw - let individual methods handle token refresh
                    Log::warning('Token refresh check failed in constructor: ' . $e->getMessage());
                }
                
                // Try to initialize, but don't fail if token is expired
                try {
                    $this->initializeDataService();
                } catch (\Exception $e) {
                    Log::warning('DataService initialization failed in constructor: ' . $e->getMessage());
                    // Don't throw - let methods handle it when they're called
                }
            }
        } catch (\Exception $e) {
            Log::error('QuickBooksService Constructor Error: ' . $e->getMessage());
            // Don't throw exception in constructor, let methods handle it
        }
    }

    /**
     * Initialize QuickBooks DataService
     */
    protected function initializeDataService()
    {
        if (!$this->token) {
            throw new \Exception('QuickBooks is not connected. Please connect your account first.');
        }

        try {
            $environment = $this->token->environment === 'production' ? 'production' : 'development';

            $this->dataService = DataService::Configure([
                'auth_mode' => 'oauth2',
                'ClientID' => $this->token->client_id,
                'ClientSecret' => $this->token->client_secret,
                'RedirectURI' => route('quickbooks.callback'),
                'scope' => 'com.intuit.quickbooks.accounting',
                'baseUrl' => $environment === 'production' ? 'Production' : 'Development',
                'accessTokenKey' => $this->token->access_token,
                'refreshTokenKey' => $this->token->refresh_token,
                'QBORealmID' => $this->token->realm_id,
            ]);
        } catch (\Exception $e) {
            Log::error('Initialize DataService Error: ' . $e->getMessage());
            throw new \Exception('Unable to initialize QuickBooks connection. Please reconnect your account.');
        }
    }

    /**
     * Get OAuth2 Login Helper
     */
    public static function getOAuthHelper($clientId, $clientSecret, $redirectUri, $environment = 'sandbox')
    {
        $baseUrl = $environment === 'production' ? 'Production' : 'Development';
        
        $dataService = DataService::Configure([
            'auth_mode' => 'oauth2',
            'ClientID' => $clientId,
            'ClientSecret' => $clientSecret,
            'RedirectURI' => $redirectUri,
            'scope' => 'com.intuit.quickbooks.accounting',
            'baseUrl' => $baseUrl,
        ]);

        return $dataService->getOAuth2LoginHelper();
    }

    /**
     * Get Authorization URL
     */
    public static function getAuthorizationUrl($clientId, $clientSecret, $redirectUri, $environment = 'sandbox')
    {
        $OAuth2LoginHelper = self::getOAuthHelper($clientId, $clientSecret, $redirectUri, $environment);
        
        return $OAuth2LoginHelper->getAuthorizationCodeURL();
    }

    /**
     * Exchange authorization code for tokens
     */
    public static function exchangeCodeForTokens($clientId, $clientSecret, $redirectUri, $authCode, $realmId, $environment = 'sandbox')
    {
        try {
            $OAuth2LoginHelper = self::getOAuthHelper($clientId, $clientSecret, $redirectUri, $environment);
            
            $accessTokenObj = $OAuth2LoginHelper->exchangeAuthorizationCodeForToken($authCode, $realmId);
            
            if (!$accessTokenObj) {
                throw new \Exception('Failed to get access token from QuickBooks');
            }

            $accessToken = $accessTokenObj->getAccessToken();
            $refreshToken = $accessTokenObj->getRefreshToken();
            $accessTokenExpiresAt = $accessTokenObj->getAccessTokenExpiresAt();
            $refreshTokenExpiresAt = $accessTokenObj->getRefreshTokenExpiresAt();

            if (empty($accessToken)) {
                throw new \Exception('Access token is empty');
            }

            // Parse expiry times properly - QuickBooks returns seconds, not datetime strings
            $accessExpiry = null;
            $refreshExpiry = null;
            
            if ($accessTokenExpiresAt) {
                // QuickBooks returns seconds as integer
                if (is_numeric($accessTokenExpiresAt)) {
                    $accessExpiry = now()->addSeconds((int)$accessTokenExpiresAt);
                } else {
                    // Fallback if it's a string
                    try {
                        $accessExpiry = \Carbon\Carbon::parse($accessTokenExpiresAt);
                    } catch (\Exception $e) {
                        $accessExpiry = now()->addHour();
                    }
                }
            } else {
                $accessExpiry = now()->addHour();
            }
            
            if ($refreshTokenExpiresAt) {
                // QuickBooks returns seconds as integer
                if (is_numeric($refreshTokenExpiresAt)) {
                    $refreshExpiry = now()->addSeconds((int)$refreshTokenExpiresAt);
                } else {
                    // Fallback if it's a string
                    try {
                        $refreshExpiry = \Carbon\Carbon::parse($refreshTokenExpiresAt);
                    } catch (\Exception $e) {
                        $refreshExpiry = now()->addDays(101);
                    }
                }
            } else {
                $refreshExpiry = now()->addDays(101);
            }
            
            Log::info('QuickBooks Token Exchange Details', [
                'has_access_token' => !empty($accessToken),
                'has_refresh_token' => !empty($refreshToken),
                'access_token_expires_in_seconds' => $accessTokenExpiresAt,
                'refresh_token_expires_in_seconds' => $refreshTokenExpiresAt,
                'access_expiry_calculated' => $accessExpiry->toDateTimeString(),
                'refresh_expiry_calculated' => $refreshExpiry->toDateTimeString(),
            ]);
            
            return [
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'access_token_expires_at' => $accessExpiry,
                'refresh_token_expires_at' => $refreshExpiry,
                'realm_id' => $realmId,
            ];
        } catch (\Exception $e) {
            Log::error('QuickBooks Token Exchange Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            throw new \Exception('Failed to exchange authorization code: ' . $e->getMessage());
        }
    }

    /**
     * Refresh access token
     */
    public function refreshAccessToken()
    {
        if (!$this->token) {
            throw new \Exception('No token found to refresh');
        }

        // Check if refresh token is still valid
        if ($this->token->refresh_token_expires_at && $this->token->refresh_token_expires_at->isBefore(now())) {
            throw new \Exception('Refresh token has expired. Please reconnect your QuickBooks account.');
        }

        try {
            $OAuth2LoginHelper = self::getOAuthHelper(
                $this->token->client_id,
                $this->token->client_secret,
                route('quickbooks.callback'),
                $this->token->environment
            );
            
            $accessTokenObj = $OAuth2LoginHelper->refreshAccessTokenWithRefreshToken($this->token->refresh_token);
            
            // Update token with new values
            $this->token->update([
                'access_token' => $accessTokenObj->getAccessToken(),
                'refresh_token' => $accessTokenObj->getRefreshToken() ?? $this->token->refresh_token, // Keep old refresh token if new one not provided
                'access_token_expires_at' => now()->addSeconds($accessTokenObj->getAccessTokenExpiresAt()),
                'refresh_token_expires_at' => $accessTokenObj->getRefreshTokenExpiresAt() 
                    ? now()->addSeconds($accessTokenObj->getRefreshTokenExpiresAt()) 
                    : $this->token->refresh_token_expires_at, // Keep old expiry if not provided
            ]);

            // Reload token from database
            $this->token->refresh();
            
            // Reinitialize data service with new token
            $this->initializeDataService();
            
            Log::info('QuickBooks access token refreshed successfully');
            return true;
        } catch (\Exception $e) {
            Log::error('QuickBooks Token Refresh Error: ' . $e->getMessage());
            throw new \Exception('Failed to refresh token: ' . $e->getMessage());
        }
    }

    /**
     * Check if token needs refresh
     */
    protected function checkAndRefreshToken()
    {
        if (!$this->token) {
            return false;
        }

        // Reload token from database to get latest values
        $this->token->refresh();

        // Check if refresh token has expired (typically 101 days for QuickBooks)
        if ($this->token->refresh_token_expires_at) {
            // Make sure it's a Carbon instance
            $refreshExpiry = $this->token->refresh_token_expires_at;
            if (is_string($refreshExpiry)) {
                $refreshExpiry = \Carbon\Carbon::parse($refreshExpiry);
            }
            
            if ($refreshExpiry->isBefore(now())) {
                Log::warning('QuickBooks refresh token has expired. User needs to reconnect.', [
                    'refresh_token_expires_at' => $this->token->refresh_token_expires_at,
                    'now' => now()->toDateTimeString()
                ]);
                // Mark connection as disconnected
                $this->token->update(['is_connected' => false]);
                throw new \Exception('QuickBooks refresh token has expired. Please reconnect your QuickBooks account.');
            }
        }

        // Refresh if access token expires in less than 5 minutes or already expired
        if ($this->token->access_token_expires_at) {
            // Make sure it's a Carbon instance
            $accessExpiry = $this->token->access_token_expires_at;
            if (is_string($accessExpiry)) {
                $accessExpiry = \Carbon\Carbon::parse($accessExpiry);
            }
            
            if ($accessExpiry->isBefore(now()->addMinutes(5))) {
                try {
                    $this->refreshAccessToken();
                } catch (\Exception $e) {
                    Log::error('Auto token refresh failed: ' . $e->getMessage());
                    // Only mark as disconnected if refresh token is expired
                    if (str_contains($e->getMessage(), 'refresh token has expired')) {
                        $this->token->update(['is_connected' => false]);
                    }
                    throw new \Exception('Failed to refresh access token. Please reconnect your QuickBooks account.');
                }
            }
        }

        return true;
    }

    /**
     * Create a vendor bill in QuickBooks
     */
    public function createVendorBill($vendorData)
    {
        $this->checkAndRefreshToken();

        if (!$this->dataService) {
            $this->initializeDataService();
        }

        try {
            // Create Vendor if not exists
            $vendor = $this->findOrCreateVendor($vendorData['vendor_name'], $vendorData['vendor_email'] ?? null);

            // Create Bill object
            $bill = new \QuickBooksOnline\API\Data\IPPBill();
            $bill->VendorRef = $vendor->Id;
            $bill->TxnDate = $vendorData['bill_date'] ?? date('Y-m-d');
            $bill->DueDate = $vendorData['due_date'] ?? date('Y-m-d', strtotime('+30 days'));
            $bill->DocNumber = $vendorData['doc_number'] ?? null;

            // Add line items
            $lineItems = [];
            foreach ($vendorData['line_items'] as $item) {
                $line = new \QuickBooksOnline\API\Data\IPPLine();
                $line->Amount = $item['amount'];
                $line->DetailType = 'AccountBasedExpenseLineDetail';
                
                $lineDetail = new \QuickBooksOnline\API\Data\IPPAccountBasedExpenseLineDetail();
                $lineDetail->AccountRef = $item['account_id'];
                $lineDetail->BillableStatus = 'NotBillable';
                
                $line->AccountBasedExpenseLineDetail = $lineDetail;
                $line->Description = $item['description'] ?? '';
                
                $lineItems[] = $line;
            }

            $bill->Line = $lineItems;
            $bill->TotalAmt = array_sum(array_column($vendorData['line_items'], 'amount'));

            // Create the bill
            $result = $this->dataService->Add($bill);

            if ($result) {
                return [
                    'success' => true,
                    'bill_id' => $result->Id,
                    'bill' => $result,
                ];
            }

            throw new \Exception('Failed to create vendor bill');
        } catch (ServiceException $e) {
            Log::error('QuickBooks Service Error: ' . $e->getMessage());
            throw new \Exception('QuickBooks API Error: ' . $e->getMessage());
        } catch (\Exception $e) {
            Log::error('QuickBooks Error: ' . $e->getMessage());
            throw new \Exception('Error creating vendor bill: ' . $e->getMessage());
        }
    }

    /**
     * Find or create a vendor
     */
    protected function findOrCreateVendor($vendorName, $vendorEmail = null)
    {
        try {
            // Try to find existing vendor in QuickBooks
            $vendors = $this->dataService->Query("SELECT * FROM Vendor WHERE DisplayName = '" . $vendorName . "'");
            
            if (!empty($vendors) && count($vendors) > 0) {
                $qbVendor = $vendors[0];
                // Save/update vendor in our database
                $this->saveVendorToDatabase($qbVendor);
                return $qbVendor;
            }

            // Create new vendor in QuickBooks
            $vendor = new \QuickBooksOnline\API\Data\IPPVendor();
            $vendor->DisplayName = $vendorName;
            
            if ($vendorEmail) {
                $vendor->PrimaryEmailAddr = new \QuickBooksOnline\API\Data\IPPEmailAddress();
                $vendor->PrimaryEmailAddr->Address = $vendorEmail;
            }

            $createdVendor = $this->dataService->Add($vendor);
            
            if (!$createdVendor) {
                throw new \Exception('Failed to create vendor');
            }

            // Save vendor to our database
            $this->saveVendorToDatabase($createdVendor);

            return $createdVendor;
        } catch (\Exception $e) {
            Log::error('Vendor Creation Error: ' . $e->getMessage());
            throw new \Exception('Error finding/creating vendor: ' . $e->getMessage());
        }
    }

    /**
     * Save vendor information to local database
     */
    protected function saveVendorToDatabase($qbVendor)
    {
        try {
            if (!$qbVendor || !isset($qbVendor->Id)) {
                return null;
            }

            $vendorData = [
                'display_name' => $qbVendor->DisplayName ?? null,
                'company_name' => $qbVendor->CompanyName ?? null,
                'email' => isset($qbVendor->PrimaryEmailAddr) ? $qbVendor->PrimaryEmailAddr->Address : null,
                'phone' => isset($qbVendor->PrimaryPhone) ? $qbVendor->PrimaryPhone->FreeFormNumber : null,
                'active' => !isset($qbVendor->Active) || $qbVendor->Active === true,
            ];

            // Handle billing address
            if (isset($qbVendor->BillAddr)) {
                $vendorData['billing_address'] = $qbVendor->BillAddr->Line1 ?? null;
                $vendorData['city'] = $qbVendor->BillAddr->City ?? null;
                $vendorData['state'] = $qbVendor->BillAddr->CountrySubDivisionCode ?? null;
                $vendorData['postal_code'] = $qbVendor->BillAddr->PostalCode ?? null;
                $vendorData['country'] = $qbVendor->BillAddr->Country ?? null;
            }

            // Handle notes
            if (isset($qbVendor->Notes)) {
                $vendorData['notes'] = $qbVendor->Notes;
            }

            // Find or create vendor in database
            $vendor = Vendor::findOrCreateByQuickBooksId($qbVendor->Id, $vendorData);

            return $vendor;
        } catch (\Exception $e) {
            Log::error('Save Vendor to Database Error: ' . $e->getMessage());
            // Don't throw exception, just log it so QuickBooks operation can continue
            return null;
        }
    }

    /**
     * Get all accounts (for expense accounts dropdown)
     */
    public function getAccounts($accountType = 'Expense')
    {
        $this->checkAndRefreshToken();

        if (!$this->dataService) {
            $this->initializeDataService();
        }

        try {
            $accounts = $this->dataService->Query("SELECT * FROM Account WHERE AccountType = '" . $accountType . "'");
            return $accounts;
        } catch (\Exception $e) {
            Log::error('Get Accounts Error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Get all vendor bills from QuickBooks
     */
    public function getVendorBills($limit = 100, $offset = 0)
    {
        $this->checkAndRefreshToken();

        if (!$this->dataService) {
            $this->initializeDataService();
        }

        try {
            // Query QuickBooks for vendor bills with vendor information
            // Using a more comprehensive query to get vendor details
            $query = "SELECT * FROM Bill ORDER BY TxnDate DESC";
            $bills = $this->dataService->Query($query);
            
            if (empty($bills)) {
                return [];
            }

            // Convert to array format for easier handling
            $billsArray = [];
            foreach ($bills as $bill) {
                $vendorName = 'N/A';
                $vendorId = null;
                
                // Extract vendor information from QuickBooks Bill object
                if (isset($bill->VendorRef)) {
                    // Try different ways to get vendor name
                    if (is_object($bill->VendorRef)) {
                        // Try different property names that QuickBooks might use
                        $vendorId = $bill->VendorRef->value ?? $bill->VendorRef->Value ?? null;
                        $vendorName = $bill->VendorRef->name ?? $bill->VendorRef->Name ?? null;
                        
                        // If name is not directly available, try to get from local database first
                        if (empty($vendorName) && $vendorId) {
                            $localVendor = Vendor::findByQuickBooksId($vendorId);
                            if ($localVendor) {
                                $vendorName = $localVendor->display_name;
                            }
                        }
                        
                        // If still no name, try to query QuickBooks for vendor details
                        if (empty($vendorName) && $vendorId) {
                            try {
                                $vendorQuery = "SELECT * FROM Vendor WHERE Id = '" . $vendorId . "'";
                                $vendors = $this->dataService->Query($vendorQuery);
                                if (!empty($vendors) && isset($vendors[0])) {
                                    $vendorName = $vendors[0]->DisplayName ?? 'N/A';
                                    // Save to local database for future use
                                    $this->saveVendorToDatabase($vendors[0]);
                                }
                            } catch (\Exception $e) {
                                Log::error('Get Vendor Name Error: ' . $e->getMessage());
                            }
                        }
                    } elseif (is_string($bill->VendorRef)) {
                        $vendorId = $bill->VendorRef;
                        // Try to get from local database
                        if ($vendorId) {
                            $localVendor = Vendor::findByQuickBooksId($vendorId);
                            if ($localVendor) {
                                $vendorName = $localVendor->display_name;
                            }
                        }
                    }
                }
                
                // Fallback to N/A if still no vendor name
                if (empty($vendorName)) {
                    $vendorName = 'N/A';
                }

                $billsArray[] = [
                    'id' => $bill->Id ?? null,
                    'doc_number' => $bill->DocNumber ?? null,
                    'txn_date' => $bill->TxnDate ?? null,
                    'due_date' => $bill->DueDate ?? null,
                    'total_amount' => $bill->TotalAmt ?? 0,
                    'vendor_name' => $vendorName,
                    'vendor_id' => $vendorId,
                    'balance' => $bill->Balance ?? 0,
                    'bill' => $bill,
                ];
            }

            // Apply limit and offset manually if needed
            if ($offset > 0 || $limit < count($billsArray)) {
                $billsArray = array_slice($billsArray, $offset, $limit);
            }

            return $billsArray;
        } catch (ServiceException $e) {
            Log::error('Get Vendor Bills Error: ' . $e->getMessage());
            throw new \Exception('QuickBooks API Error: ' . $e->getMessage());
        } catch (\Exception $e) {
            Log::error('Get Vendor Bills Error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Sync all vendors from QuickBooks to local database
     */
    public function syncVendorsFromQuickBooks()
    {
        $this->checkAndRefreshToken();

        if (!$this->dataService) {
            $this->initializeDataService();
        }

        try {
            $query = "SELECT * FROM Vendor";
            $qbVendors = $this->dataService->Query($query);
            
            if (empty($qbVendors)) {
                return ['success' => true, 'count' => 0, 'message' => 'No vendors found in QuickBooks'];
            }

            $syncedCount = 0;
            foreach ($qbVendors as $qbVendor) {
                $vendor = $this->saveVendorToDatabase($qbVendor);
                if ($vendor) {
                    $syncedCount++;
                }
            }

            return [
                'success' => true,
                'count' => $syncedCount,
                'message' => "Successfully synced {$syncedCount} vendors from QuickBooks"
            ];
        } catch (ServiceException $e) {
            Log::error('Sync Vendors Error: ' . $e->getMessage());
            throw new \Exception('QuickBooks API Error: ' . $e->getMessage());
        } catch (\Exception $e) {
            Log::error('Sync Vendors Error: ' . $e->getMessage());
            throw new \Exception('Error syncing vendors: ' . $e->getMessage());
        }
    }

    /**
     * Disconnect QuickBooks
     */
    public function disconnect()
    {
        if ($this->token) {
            $this->token->update([
                'is_connected' => false,
                'access_token' => null,
                'refresh_token' => null,
            ]);
        }
    }
}

