<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Vendor Bill</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h3 class="mb-0">Create Vendor Bill in QuickBooks</h3>
                    </div>
                    <div class="card-body">
                        @if(session('error'))
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                {{ session('error') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif

                        <form action="{{ route('quickbooks.store-vendor-bill') }}" method="POST" id="vendorBillForm">
                            @csrf

                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <label for="vendor_name" class="form-label">Vendor Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="vendor_name" name="vendor_name" 
                                           value="{{ old('vendor_name') }}" required>
                                </div>

                                <div class="col-md-6">
                                    <label for="vendor_email" class="form-label">Vendor Email</label>
                                    <input type="email" class="form-control" id="vendor_email" name="vendor_email" 
                                           value="{{ old('vendor_email') }}">
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-4">
                                    <label for="bill_date" class="form-label">Bill Date <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="bill_date" name="bill_date" 
                                           value="{{ old('bill_date', date('Y-m-d')) }}" required>
                                </div>

                                <div class="col-md-4">
                                    <label for="due_date" class="form-label">Due Date</label>
                                    <input type="date" class="form-control" id="due_date" name="due_date" 
                                           value="{{ old('due_date') }}">
                                </div>

                                <div class="col-md-4">
                                    <label for="doc_number" class="form-label">Document Number</label>
                                    <input type="text" class="form-control" id="doc_number" name="doc_number" 
                                           value="{{ old('doc_number') }}">
                                </div>
                            </div>

                            <hr>

                            <h5 class="mb-3">Line Items</h5>
                            <div id="lineItems">
                                <div class="line-item mb-3 p-3 border rounded">
                                    <div class="row">
                                        <div class="col-md-5">
                                            <label class="form-label">Description <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="line_items[0][description]" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Account <span class="text-danger">*</span></label>
                                            <select class="form-select" name="line_items[0][account_id]" required>
                                                <option value="">Select Account</option>
                                                @if(isset($accounts))
                                                    @foreach($accounts as $account)
                                                        <option value="{{ $account->Id }}">{{ $account->Name }}</option>
                                                    @endforeach
                                                @endif
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Amount <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" class="form-control" name="line_items[0][amount]" required>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button type="button" class="btn btn-secondary mb-3" onclick="addLineItem()">+ Add Line Item</button>

                            <div class="d-grid gap-2 mt-4">
                                <button type="submit" class="btn btn-success btn-lg">Create Vendor Bill in QuickBooks</button>
                                <a href="{{ route('quickbooks.index') }}" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let lineItemIndex = 1;

        function addLineItem() {
            const lineItemsDiv = document.getElementById('lineItems');
            const newLineItem = document.createElement('div');
            newLineItem.className = 'line-item mb-3 p-3 border rounded';
            newLineItem.innerHTML = `
                <div class="row">
                    <div class="col-md-5">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="line_items[${lineItemIndex}][description]" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Account <span class="text-danger">*</span></label>
                        <select class="form-select" name="line_items[${lineItemIndex}][account_id]" required>
                            <option value="">Select Account</option>
                            @if(isset($accounts))
                                @foreach($accounts as $account)
                                    <option value="{{ $account->Id }}">{{ $account->Name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Amount <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" class="form-control" name="line_items[${lineItemIndex}][amount]" required>
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button type="button" class="btn btn-danger" onclick="removeLineItem(this)">×</button>
                    </div>
                </div>
            `;
            lineItemsDiv.appendChild(newLineItem);
            lineItemIndex++;
        }

        function removeLineItem(button) {
            button.closest('.line-item').remove();
        }
    </script>
</body>
</html>

