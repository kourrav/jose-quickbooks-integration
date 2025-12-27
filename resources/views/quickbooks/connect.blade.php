<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connect QuickBooks</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h3 class="mb-0">Connect QuickBooks</h3>
                    </div>
                    <div class="card-body">
                        @if(session('error'))
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                {{ session('error') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif

                        <form action="{{ route('quickbooks.store-credentials') }}" method="POST">
                            @csrf

                            <div class="mb-3">
                                <label for="client_id" class="form-label">Client ID <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="client_id" name="client_id" 
                                       value="{{ old('client_id') }}" required>
                                <small class="form-text text-muted">Get this from your QuickBooks App on developer.intuit.com</small>
                            </div>

                            <div class="mb-3">
                                <label for="client_secret" class="form-label">Client Secret <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="client_secret" name="client_secret" 
                                       value="{{ old('client_secret') }}" required>
                                <small class="form-text text-muted">Get this from your QuickBooks App on developer.intuit.com</small>
                            </div>

                            <div class="mb-3">
                                <label for="environment" class="form-label">Environment <span class="text-danger">*</span></label>
                                <select class="form-select" id="environment" name="environment" required>
                                    <option value="sandbox" {{ old('environment') == 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                                    <option value="production" {{ old('environment') == 'production' ? 'selected' : '' }}>Production (Live)</option>
                                </select>
                                <small class="form-text text-muted">Use Sandbox for testing, Production for live data</small>
                            </div>

                            <div class="alert alert-info">
                                <strong>Important:</strong> Make sure to add this redirect URI in your QuickBooks App settings:
                                <br><code>{{ route('quickbooks.callback') }}</code>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary btn-lg">Connect to QuickBooks</button>
                                <a href="{{ route('quickbooks.index') }}" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

