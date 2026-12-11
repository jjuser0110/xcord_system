@extends('layouts.app')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <h4 class="py-3 breadcrumb-wrapper mb-4">
        <a class="text-muted fw-light" href="{{route('user.index')}}">Company Staff /</a>
         @if (isset($user)) Edit @else Create @endif
    </h4>
    <div class="row">
        <div class="col-12">
            <div class="card">
            <h5 class="card-header">Company Staff Details</h5>
            <div class="card-body">
                <form class="row g-3" enctype="multipart/form-data" @if (isset($user)) method="post" action="{{ route('user.update',$user) }}" @else method="post" action="{{ route('user.store') }}" @endif onsubmit="showLoading()">
                @csrf

                {{-- <div class="col-md-6">
                    <label class="form-label" for="name">Name</label>
                    <input
                    type="text"
                    class="form-control"
                    placeholder="John Doe"
                    name="name"
                    value="{{$user->name??''}}"
                    required/>
                </div> --}}

                <div class="col-md-6">
                    <label class="form-label" for="username">Username</label>
                    <input
                    type="text"
                    class="form-control"
                    placeholder="johndoe"
                    name="username"
                    value="{{$user->username??''}}"
                    required/>
                </div>

                {{-- <div class="col-md-6">
                    <label class="form-label" for="email">Email</label>
                    <input
                    type="email"
                    class="form-control"
                    placeholder="john@example.com"
                    name="email"
                    value="{{$user->email??''}}"/>
                </div> --}}

                <div class="col-md-6">
                    <label class="form-label" for="password">Password @if(isset($user)) <small class="text-muted">(Leave blank to keep current)</small> @endif</label>
                    <input
                    type="password"
                    class="form-control"
                    placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;"
                    name="password"
                    @if(!isset($user)) required @endif/>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="role_id">Role</label>
                    <select name="role_id" id="role_id" class="form-select" required>
                        <option value="" disabled selected>Select Role</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}"
                                {{ (isset($user) && $user->role_id == $role->id) ? 'selected' : '' }}>
                                {{ $role->title }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- <div class="col-md-6">
                    <label class="form-label" for="role_name">Role</label>
                    <input type="text" class="form-control" value="Company Staff" readonly disabled />
                    <input type="hidden" name="role_id" value="{{ $companyStaffRole->id ?? '' }}" />
                </div> --}}

                <div class="col-md-6">
                    <label class="form-label" for="country_id">Country</label>
                    <select name="country_id" id="country_id" class="form-select" required @if(isset($disableCountry) && $disableCountry) disabled @endif>
                        <option value="" disabled {{ !isset($user) && !isset($disableCountry) ? 'selected' : '' }}>Select Country</option>
                        @foreach($countries as $country)
                            <option value="{{ $country->id }}"
                                {{ ((isset($user) && $user->country_id == $country->id) || (isset($disableCountry) && $disableCountry)) ? 'selected' : '' }}>
                                {{ $country->name }}
                            </option>
                        @endforeach
                    </select>

                    @if(isset($disableCountry) && $disableCountry)
                        <input type="hidden" name="country_id" value="{{ $countries->first()->id ?? '' }}">
                    @endif
                </div>

                <div class="col-12">
                    <label class="form-label">Can also view</label>
                    <div class="d-flex flex-wrap gap-4">
                        @foreach($allCountries as $country)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="view_country_ids[]" value="{{ $country->id }}"
                                       id="view_country_{{ $country->id }}"
                                       {{ in_array($country->id, old('view_country_ids', $viewCountryIds ?? [])) ? 'checked' : '' }}>
                                <label class="form-check-label" for="view_country_{{ $country->id }}">{{ $country->label }}</label>
                            </div>
                        @endforeach
                    </div>
                    <small class="text-muted">The main country above is always included. Tick more to let this staff switch between companies.</small>
                </div>

                <hr>
                <div class="col-12">
                    <button type="submit" name="submitButton" class="btn btn-primary">Submit</button>
                </div>
                </form>
            </div>
            </div>
        </div>
    </div>
</div>
<!-- / Content -->
@endsection

@section('scripts')
@endsection
