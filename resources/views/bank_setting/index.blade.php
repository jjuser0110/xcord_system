@extends('layouts.app')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <h4 class="py-3 breadcrumb-wrapper mb-4">
        <span class="text-muted fw-light">Master Setting /</span> Bank Accounts
    </h4>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Bank Accounts List</h5>
            <a href="{{ route('bank_setting.create') }}" class="btn btn-primary">
                <i class="bx bx-plus me-1"></i> Add Bank Account
            </a>
        </div>
        <div class="card-body">
            @if($bank_settings->count() > 1)
                <p class="text-muted small mb-2">
                    <i class="bx bx-info-circle"></i> Long press a row, then drag it up or down to rearrange. This arrangement is used on the Add Transaction page.
                </p>
            @endif

            <!-- Shown only after the arrangement is changed -->
            <form id="reorderForm" method="POST" action="{{ route('bank_setting.reorder') }}" class="alert alert-warning d-none d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                @csrf
                <span><i class="bx bx-error-circle"></i> You have unsaved changes to the bank account arrangement.</span>
                <div id="reorderInputs"></div>
                <div>
                    <button type="button" class="btn btn-sm btn-label-secondary" onclick="cancelReorder()">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="bx bx-save me-1"></i> Save Arrangement
                    </button>
                </div>
            </form>

            <div class="table-responsive text-nowrap">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th style="width: 1%;"></th>
                            <th>No.</th>
                            <th>Color</th>
                            <th>Bank Account <small class="text-muted">(Owner - Bank - Amount)</small></th>
                            <th>Country</th>
                            <th>Capital</th>
                            <th>Current Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="bankSettingSortable">
                        @php
                            $paletteMap = [
                                'white'      => ['hex' => '#ffffff', 'text' => '#333333'],
                                'red'        => ['hex' => '#ff3e1d', 'text' => '#ffffff'],
                                'pink'       => ['hex' => '#ffdbeb', 'text' => '#333333'],
                                'blue'       => ['hex' => '#2a5d96', 'text' => '#ffffff'],
                                'lightblue'  => ['hex' => '#7ad3ff', 'text' => '#333333'],
                                'green'      => ['hex' => '#6aae46', 'text' => '#ffffff'],
                                'lightgreen' => ['hex' => '#b1f08a', 'text' => '#333333'],
                            ];
                        @endphp
                        @forelse($bank_settings as $setting)
                        @php
                            $colorKey = strtolower(trim($setting->color ?? 'white'));
                            $bgHex = $paletteMap[$colorKey]['hex'] ?? '#ffffff';
                            $textHex = $paletteMap[$colorKey]['text'] ?? '#333333';

                            $rowNumber = $loop->iteration;
                        @endphp
                            <tr data-id="{{ $setting->id }}" class="{{ $setting->is_active ? '' : 'row-inactive' }}">
                            <td class="text-muted drag-grip" title="Long press and drag to rearrange"><i class="bx bx-grid-vertical"></i></td>
                            <td class="row-number">{{ $rowNumber }}</td>
                            <td>
                                <span class="badge" style="background-color: {{ $bgHex }}; color: {{ $textHex }}; border: 1px solid #ddd;">
                                    {{ ucfirst($colorKey) }}
                                </span>
                            </td>
                            <!-- Bank Account column format -->
                            <td><strong>{{ $setting->owner_name }} - {{ $setting->bank->short_name ?? '-' }} - {{ number_format($setting->amount, 2) }}</strong></td>
                            <td>{{ $setting->country->label ?? '-' }}</td>
                            <td>{{ number_format($setting->capital, 2) }}</td>

                            <!-- Clickable Amount Column to trigger adjustment modal -->
                            <td>
                                <a href="javascript:void(0);" class="fw-bold text-primary text-decoration-underline"
                                   onclick="openAmountModal('{{ $setting->id }}', '{{ $setting->amount }}', '{{ $setting->owner_name }} - {{ $setting->bank->bank_name ?? '' }}')">
                                    {{ number_format($setting->amount, 2) }} <i class="bx bx-edit fs-small"></i>
                                </a>
                            </td>
                            <td>
                                @if($setting->is_active)
                                    <span class="badge bg-label-success">Active</span>
                                @else
                                    <span class="badge bg-label-danger">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-inline-block text-nowrap">
                                    <a href="{{ route('bank_setting.edit', $setting) }}" class="btn btn-sm btn-icon item-edit me-4" onclick="showLoading()" title="Edit">
                                        <i class="bx bx-edit-alt"></i>Edit
                                    </a>

                                    @if($setting->is_active)
                                        <form method="POST" action="{{ route('bank_setting.inactive', $setting) }}" class="d-inline"
                                              onsubmit="if(!confirm({{ json_encode('Deactivate ' . $setting->owner_name . ' - ' . ($setting->bank->short_name ?? '') . '? It will no longer appear on the Add Transaction page, but all its records stay visible.') }})){return false;} showLoading();">
                                            @csrf
                                            <button type="submit" class="btn btn-label-warning btn-sm me-2" title="Deactivate">
                                                <i class="bx bx-block"></i>Deactivate
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('bank_setting.active', $setting) }}" class="d-inline"
                                              onsubmit="if(!confirm({{ json_encode('Activate ' . $setting->owner_name . ' - ' . ($setting->bank->short_name ?? '') . '? It will appear on the Add Transaction page again.') }})){return false;} showLoading();">
                                            @csrf
                                            <button type="submit" class="btn btn-label-success btn-sm me-2" title="Activate">
                                                <i class="bx bx-check-circle"></i>Activate
                                            </button>
                                        </form>
                                    @endif

                                    @php
                                        $targets = ($moveTargets[$setting->country->currency_code ?? ''] ?? collect())
                                            ->where('id', '!=', $setting->country_id)
                                            ->map(fn ($c) => ['id' => $c->id, 'label' => $c->label])
                                            ->values();
                                        $moveHistory = $setting->moves->map(fn ($m) => [
                                            'date'    => $m->created_at->format('d/m/Y H:i'),
                                            'from'    => $m->fromCountry->label ?? '-',
                                            'to'      => $m->toCountry->label ?? '-',
                                            'balance' => number_format($m->balance, 2),
                                            'by'      => $m->movedBy->name ?? '-',
                                            'remark'  => $m->remark,
                                        ])->values();
                                        $moveName = $setting->owner_name . ' - ' . ($setting->bank->short_name ?? '') . ' - ' . number_format($setting->amount, 2);
                                        $moveFrom = $setting->country->label ?? '-';
                                    @endphp
                                    @if($targets->isNotEmpty() || $moveHistory->isNotEmpty())
                                        <button type="button" class="btn btn-label-info btn-sm me-2" title="Move to another company"
                                                onclick='openMoveModal({{ $setting->id }}, @json($moveName), @json($moveFrom), @json($targets), @json($moveHistory))'>
                                            <i class="bx bx-transfer-alt"></i>Move
                                        </button>
                                    @endif

                                    <button type="button" class="btn btn-label-danger btn-sm item-delete" onclick="if(confirm('Are you sure you want to delete?')){showLoading();window.location.href='{{ route('bank_setting.destroy',$setting) }}'}" title="Delete">
                                        <i class="bx bx-trash"></i>Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="9" class="text-center">No bank account settings found.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Amount Adjustment Modal -->
<div class="modal fade" id="amountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form id="amountAdjustmentForm" method="POST" action="{{ route('bank_setting.updateAmount', 'PLACEHOLDER') }}">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalBankTitle">Adjust Bank Amount</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">New Amount Balance</label>
                        <input type="number" step="0.01" min="0" class="form-control" name="amount" id="modal_amount" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Purpose</label>
                        <select class="form-select" disabled>
                            <option value="" disabled>Select Purpose</option>
                            @foreach($purposes as $purpose)
                                <option value="{{ $purpose->id }}" {{ $purpose->id == 2 ? 'selected' : '' }}>
                                    {{ $purpose->title }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="purpose_id" value="2">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remark</label>
                        <textarea class="form-control" name="remark" rows="3" placeholder="Reason for balance change..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Move Account Modal -->
<div class="modal fade" id="moveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <form id="moveForm" method="POST" action="{{ route('bank_setting.move', 'PLACEHOLDER') }}"
              onsubmit="if(!confirm('Move this account and ALL its transactions to the selected company? The current company will no longer see it.')){return false;} showLoading();">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Move Account to Another Company</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1"><strong id="moveAccountName"></strong></p>
                    <p class="text-muted mb-3">Current company: <span id="moveFromCompany"></span></p>

                    <div id="moveFields">
                        <div class="mb-3">
                            <label class="form-label">Move to</label>
                            <select class="form-select" name="to_country_id" id="moveTarget" required></select>
                            <small class="text-muted">The account moves with all its transactions, logs, snapshots and settlements. Balance stays the same. You can move it back later.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Remark</label>
                            <textarea class="form-control" name="remark" rows="2" placeholder="Reason for moving..."></textarea>
                        </div>
                    </div>
                    <div id="moveNoTarget" class="alert alert-warning d-none">No other active company uses this currency.</div>

                    <h6 class="mt-4">Move History</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead>
                                <tr><th>Date</th><th>From</th><th>To</th><th>Balance</th><th>By</th><th>Remark</th></tr>
                            </thead>
                            <tbody id="moveHistory"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary" id="moveSubmit">Move Account</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function openMoveModal(bankSettingId, accountName, fromCompany, targets, history) {
        document.getElementById('moveAccountName').innerText = accountName;
        document.getElementById('moveFromCompany').innerText = fromCompany;

        const select = document.getElementById('moveTarget');
        select.innerHTML = '';
        targets.forEach(function (t) {
            const opt = document.createElement('option');
            opt.value = t.id;
            opt.textContent = t.label;
            select.appendChild(opt);
        });
        const hasTarget = targets.length > 0;
        document.getElementById('moveFields').classList.toggle('d-none', !hasTarget);
        document.getElementById('moveNoTarget').classList.toggle('d-none', hasTarget);
        document.getElementById('moveSubmit').classList.toggle('d-none', !hasTarget);
        select.disabled = !hasTarget;

        const tbody = document.getElementById('moveHistory');
        tbody.innerHTML = '';
        if (history.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'text-center text-muted';
            td.textContent = 'Never moved';
            tr.appendChild(td);
            tbody.appendChild(tr);
        }
        history.forEach(function (h) {
            const tr = document.createElement('tr');
            [h.date, h.from, h.to, h.balance, h.by, h.remark || ''].forEach(function (v) {
                const td = document.createElement('td');
                td.textContent = v;
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });

        const baseRoute = "{{ route('bank_setting.move', 'PLACEHOLDER') }}";
        document.getElementById('moveForm').action = baseRoute.replace('PLACEHOLDER', bankSettingId);

        new bootstrap.Modal(document.getElementById('moveModal')).show();
    }
</script>

<script>
    function openAmountModal(bankSettingId, currentAmount, bankInfo) {
        document.getElementById('modalBankTitle').innerText = 'Adjust Amount: ' + bankInfo;
        document.getElementById('modal_amount').value = currentAmount;

        // Grab the template route generated by Blade and swap out the placeholder safely
        let actionUrl = document.getElementById('amountAdjustmentForm').getAttribute('action');
        // If it was already replaced previously, ensure we reset or cleanly substitute:
        let baseRoute = "{{ route('bank_setting.updateAmount', 'PLACEHOLDER') }}";

        document.getElementById('amountAdjustmentForm').action = baseRoute.replace('PLACEHOLDER', bankSettingId);

        var myModal = new bootstrap.Modal(document.getElementById('amountModal'));
        myModal.show();
    }
</script>

<style>
    #bankSettingSortable tr[data-id] { cursor: grab; user-select: none; -webkit-user-select: none; }
    #bankSettingSortable .drag-grip { font-size: 1.2rem; }
    #bankSettingSortable .sortable-chosen { background-color: #f1f4ff; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15); }
    #bankSettingSortable .sortable-ghost { opacity: 0.4; }
    #bankSettingSortable tr.row-inactive > td { background-color: #f5f5f9; color: #a1acb8; }
</style>
@endsection

@section('page-js')
<script src="{{ asset('assets/vendor/libs/sortablejs/sortable.js') }}"></script>
<script>
    let reorderDirty = false;

    document.addEventListener('DOMContentLoaded', function () {
        const tbody = document.getElementById('bankSettingSortable');
        if (!tbody || tbody.querySelectorAll('tr[data-id]').length < 2) {
            return;
        }

        Sortable.create(tbody, {
            draggable: 'tr[data-id]',
            delay: 300,                    // Long press (300ms) before dragging starts, mouse and touch
            touchStartThreshold: 5,        // Small finger movement during the press won't cancel it
            filter: 'a, button',           // Edit/Delete/amount links keep working normally
            preventOnFilter: false,
            animation: 150,
            onEnd: function (evt) {
                if (evt.oldIndex === evt.newIndex) {
                    return;
                }
                renumberRows();
                reorderDirty = true;
                document.getElementById('reorderForm').classList.remove('d-none');
            }
        });

        document.getElementById('reorderForm').addEventListener('submit', function () {
            const container = document.getElementById('reorderInputs');
            container.innerHTML = '';
            tbody.querySelectorAll('tr[data-id]').forEach(function (row) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = row.dataset.id;
                container.appendChild(input);
            });
            reorderDirty = false;
            showLoading();
        });

        window.addEventListener('beforeunload', function (e) {
            if (reorderDirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    });

    // "No." column counts up from the top (1, 2, 3...), same as on page load
    function renumberRows() {
        document.querySelectorAll('#bankSettingSortable tr[data-id]').forEach(function (row, index) {
            row.querySelector('.row-number').innerText = index + 1;
        });
    }

    function cancelReorder() {
        reorderDirty = false;
        showLoading();
        window.location.reload();
    }
</script>
@endsection
