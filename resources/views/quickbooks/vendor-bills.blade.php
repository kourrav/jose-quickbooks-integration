<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vendor Bills - QuickBooks Integration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <h3 class="mb-0">Vendor Bills List</h3>
                        <div>
                            <a href="{{ route('quickbooks.index') }}" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                            <a href="{{ route('quickbooks.create-vendor-bill') }}" class="btn btn-success btn-sm">Create New Bill</a>
                        </div>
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

                        @if(empty($bills) || count($bills) == 0)
                            <div class="alert alert-info">
                                <h5>No Vendor Bills Found</h5>
                                <p>There are no vendor bills in your QuickBooks account yet.</p>
                                <a href="{{ route('quickbooks.create-vendor-bill') }}" class="btn btn-primary">Create Your First Vendor Bill</a>
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Bill ID</th>
                                            <th>Doc Number</th>
                                            <th>Vendor Name</th>
                                            <th>Transaction Date</th>
                                            <th>Due Date</th>
                                            <th>Total Amount</th>
                                            <th>Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($bills as $bill)
                                            <tr>
                                                <td><code>{{ $bill['id'] ?? 'N/A' }}</code></td>
                                                <td>{{ $bill['doc_number'] ?? 'N/A' }}</td>
                                                <td>{{ $bill['vendor_name'] ?? 'N/A' }}</td>
                                                <td>{{ $bill['txn_date'] ? \Carbon\Carbon::parse($bill['txn_date'])->format('Y-m-d') : 'N/A' }}</td>
                                                <td>{{ $bill['due_date'] ? \Carbon\Carbon::parse($bill['due_date'])->format('Y-m-d') : 'N/A' }}</td>
                                                <td><strong>${{ number_format($bill['total_amount'] ?? 0, 2) }}</strong></td>
                                                <td>${{ number_format($bill['balance'] ?? 0, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="table-info">
                                            <th colspan="5" class="text-end">Total Bills:</th>
                                            <th>{{ count($bills) }}</th>
                                            <th></th>
                                        </tr>
                                    </tfoot>
                                </table>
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

