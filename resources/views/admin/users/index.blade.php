@extends('layouts.app')
@section('title', 'Users')
@section('content')
@php
    $filterKeys = ['q', 'department_id', 'role_id', 'user_type'];
    $activeFilters = collect(request()->only($filterKeys))->filter(fn ($v) => $v !== null && $v !== '')->count();
    $totalAll = $typeCounts->sum();
@endphp
<div class="card inv-panel inv-panel-open mb-3">
    <div class="inv-chips p-3 pb-2">
        <a href="{{ route('admin.users.index', request()->except(['user_type', 'page'])) }}" class="inv-chip {{ request('user_type') ? '' : 'active' }}">All <strong>{{ $totalAll }}</strong></a>
        @foreach(\App\Models\User::TYPES as $k => $label)
            <a href="{{ route('admin.users.index', request()->except(['user_type', 'page']) + ['user_type' => $k]) }}" class="inv-chip {{ request('user_type') === $k ? 'active' : '' }}">{{ $label }} <strong>{{ $typeCounts[$k] ?? 0 }}</strong></a>
        @endforeach
    </div>
    <form method="GET" class="filter-card" id="uf-filter">
        @if(request('user_type'))<input type="hidden" name="user_type" value="{{ request('user_type') }}">@endif
        <div class="filter-body"><div class="row g-2 align-items-end">
            <div class="col-12 col-md-5 col-xl-4">
                <label class="form-label">Search</label>
                <div class="input-icon"><x-icon name="search" :size="15"/><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Name, designation, email, employee ID" autofocus></div>
            </div>
            <div class="col-6 col-md-3 col-xl-3">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-select" data-ss="All departments" data-ss-clear="1"><option value="">All departments</option>
                    @foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label">Role</label>
                <select name="role_id" class="form-select" data-ss="All roles" data-ss-clear="1"><option value="">All roles</option>
                    @foreach($roles as $r)<option value="{{ $r->id }}" @selected(request('role_id') == $r->id)>{{ $r->name }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-xl filter-btns">
                <div class="fb-main"><button class="btn btn-primary"><x-icon name="search" :size="15"/> Search</button>
                <a href="{{ url()->current() }}" class="btn btn-outline-secondary">Reset @if($activeFilters)<span class="filter-count">{{ $activeFilters }}</span>@endif</a></div>
                @can('user.create')<div class="fb-side"><a href="{{ route('admin.users.create') }}" class="btn btn-success">+ New user</a></div>@endcan
            </div>
        </div></div>
    </form>
</div>
@push('scripts')
<script src="{{ asset('js/searchable-select.js') }}"></script>
<script>
// pick from the searchable lists, then the list updates straight away
document.querySelectorAll('#uf-filter select[data-ss]').forEach(function (s) { searchableSelect(s, s.dataset.ss); s.addEventListener('change', function () { s.form.submit(); }); });
</script>
@endpush
<div class="inv-summary"><span>@if($activeFilters)Found @else Total @endif<strong class="text-body">{{ $users->total() }}</strong> {{ \Illuminate\Support\Str::plural('user', $users->total()) }}</span></div>
<table class="table table-sm bg-white align-middle">
    <thead class="table-light"><tr><th>Employee ID</th><th>Name</th><th>Designation</th><th>Type</th><th>Email</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse($users as $u)
        <tr class="row-link" data-href="{{ route('admin.users.show', $u) }}">
            <td class="text-nowrap">{{ $u->employee_id }}</td>
            <td><a href="{{ route('admin.users.show', $u) }}" class="ticket-link">{{ $u->name }}</a>@if($u->is_department_head) <span class="badge text-bg-info">Head</span>@endif</td>
            <td>{{ $u->designation?->name }}</td>
            <td><span class="badge text-bg-{{ $u->canLogin() ? 'primary' : 'secondary' }}">{{ $u->type_label }}</span></td>
            <td>{{ $u->email ?: '—' }}</td>
            <td>
                @if(! $u->canLogin())<span class="badge text-bg-light border">No login</span>
                @elseif(! $u->is_active)<span class="badge text-bg-secondary">Disabled</span>
                @elseif($u->locked_until && $u->locked_until->isFuture())<span class="badge text-bg-danger">Locked</span>
                @else<span class="badge text-bg-success">Active</span>@endif
            </td>
            <td class="text-end"><a href="{{ route('admin.users.show', $u) }}" class="btn btn-sm btn-outline-primary"><x-icon name="eye" :size="14"/> View</a></td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-center text-muted py-4">No users found.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $users->links() }}
@include('inventory._rowlink')
@endsection
