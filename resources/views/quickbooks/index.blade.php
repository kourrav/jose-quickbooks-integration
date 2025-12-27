<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuickBooks Integration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h3 class="mb-0">QuickBooks Integration</h3>
                    </div>
                    <div class="card-body">
                        @if(session('success'))
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                {{ session('success') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif

                        @if(session('error'))
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                {{ session('error') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif

                        @if($token && $token->is_connected)
                            <div class="alert alert-success">
                                <h5>✓ QuickBooks Connected</h5>
                                <p><strong>Environment:</strong> {{ ucfirst($token->environment) }}</p>
                                <p><strong>Realm ID:</strong> {{ $token->realm_id }}</p>
                                <p><strong>Connected At:</strong> {{ $token->updated_at->format('Y-m-d H:i:s') }}</p>
                            </div>

                            <div class="d-grid gap-2">
                                <a href="{{ route('quickbooks.create-vendor-bill') }}" class="btn btn-success btn-lg">
                                    Create Vendor Bill
                                </a>
                                <a href="{{ route('quickbooks.vendor-bills') }}" class="btn btn-info btn-lg">
                                    View All Vendor Bills
                                </a>
                                <form action="{{ route('quickbooks.disconnect') }}" method="POST" class="mt-2">
                                    @csrf
                                    <button type="submit" class="btn btn-danger btn-lg w-100" onclick="return confirm('Are you sure you want to disconnect?')">
                                        Disconnect QuickBooks
                                    </button>
                                </form>
                            </div>
                        @else
                            <div class="alert alert-warning">
                                <h5>QuickBooks Not Connected</h5>
                                <p>Please connect your QuickBooks account to start using the integration.</p>
                            </div>

                            <div class="d-grid">
                                <a href="{{ route('quickbooks.connect') }}" class="btn btn-primary btn-lg">
                                    Connect QuickBooks
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

