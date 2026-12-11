@extends('layouts.app')
@section('content')
    <!-- Content -->

    <div class="container-xxl flex-grow-1 container-p-y">
        <h4 class="py-3 breadcrumb-wrapper mb-4"><span class="text-muted fw-light">Company Staff </span></h4>

        <!-- DataTable with Buttons -->
        <div class="card">
            <div class="card-header flex-column flex-md-row">
                <div class="head-label">
                    <h5 class="card-title mb-0">Company Staff Listing</h5>
                </div>
                <div class="dt-action-buttons text-end pt-3 pt-md-0">
                    <div class="dt-buttons">
                        <a class="dt-button create-new btn btn-primary" type="button" href="{{route('user.create')}}" onclick="showLoading()">
                            <span><i class="bx bx-plus me-sm-1"></i>
                                <span class="d-none d-sm-inline-block">Add New Record</span>
                            </span>
                        </a>
                    </div>
                </div>
            </div>
            <div class="d-none">
                <form method="GET" action="{{ route('user.index') }}" id="statusFilterForm" class="d-inline-flex align-items-center gap-2 me-3">
                    <label for="status" class="mb-0">Status:</label>
                    <select name="status" id="status" class="form-select form-select-sm w-auto" onchange="showLoading();this.form.submit()">
                        <option value="all" {{ $status === 'all' ? 'selected' : '' }}>All</option>
                        <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $status === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </form>
            </div>
            <div class="card-datatable text-nowrap">
                <table class="dt-column-search table table-bordered" id="mytable">
                    <thead>
                        <tr>
                            {{-- <th>Name</th> --}}
                            {{-- <th>Email</th> --}}
                            {{-- <th>Role</th> --}}
                            <th>UserName</th>
                            <th>Country/Currency</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $row)
                        <tr>
                            {{-- <td>{{$row?->name??""}}</td> --}}
                            {{-- <td>{{$row?->email??""}}</td> --}}
                            {{-- <td>{{$row?->role?->title??""}}</td> --}}
                            <td>{{$row?->username??""}}</td>
                            <td>{{$row?->country?->name??""}} / {{$row->country?->currency_code??""}}</td>
                            <td>
                                @if($row->is_active == 1)
                                    <span class="badge bg-label-success">Active</span>
                                @else
                                    <span class="badge bg-label-secondary">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-inline-block text-nowrap">
                                    <a href="{{ route('user.edit', $row) }}" class="btn btn-sm btn-icon item-edit me-4" onclick="showLoading()" title="Edit">
                                        <i class="bx bx-edit-alt"></i>Edit
                                    </a>

                                    <form method="POST" action="{{ route('user.toggle_status', $row) }}" class="d-inline"
                                        onsubmit="if(confirm('{{ $row->is_active == 1 ? 'Deactivate this user? They will be logged out and cannot log in.' : 'Activate this user?' }}')){showLoading();return true;}return false;">
                                        @csrf
                                        @if($row->is_active == 1)
                                            <button type="submit" class="btn btn-label-warning btn-sm me-2" title="Deactivate">
                                                <i class="bx bx-block"></i>Deactivate
                                            </button>
                                        @else
                                            <button type="submit" class="btn btn-label-success btn-sm me-2" title="Activate">
                                                <i class="bx bx-check-circle"></i>Activate
                                            </button>
                                        @endif
                                    </form>

                                    <button type="button" class="btn btn-label-danger btn-sm item-delete" onclick="if(confirm('Are you sure you want to delete?')){showLoading();window.location.href='{{ route('user.destroy', $row) }}'}" title="Delete">
                                        <i class="bx bx-trash"></i>Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <!-- / Content -->


    @endsection
    @section('page-js')
    @endsection
    @section('scripts')
      <script>
    $(function(){
      var table = $('#mytable').DataTable({
        responsive: true,
        pageLength: 10,
        displayLength: 7,
        lengthMenu: [7, 10, 25, 50, 75, 100],
      });

      // Put the STATUS filter just before the Search box
      $('#statusFilterForm').prependTo('#mytable_filter');
    });
  </script>
    @endsection
