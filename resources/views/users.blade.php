@extends('settings-shell')
@section('settings-content')
<div class="settings-access">
@if($editing)
    <div class="page-head">
        <h2>{{ $account ? 'Edit akses pengguna' : 'Tambah pengguna' }}</h2>
        <a class="access-link" href="{{ route('settings.users') }}">← Daftar pengguna</a>
    </div>
    <form method="post" action="{{ $account ? route('users.update', $account) : route('users.store') }}" id="access-editor">
        @csrf
        @if($account) @method('PATCH') @endif
        @include('user-access-fields')
        <div class="access-save">
            @if($account)<span>Menyimpan perubahan akan mengakhiri sesi pengguna ini.</span>@endif
            <a class="access-link" href="{{ route('settings.users') }}">Batal</a>
            <button class="primary">{{ $account ? 'Simpan akses' : 'Buat akun' }}</button>
        </div>
    </form>
@else
    <div class="page-head">
        <div><h2>Pengguna &amp; akses</h2><p>{{ $users->count() }} akun terdaftar</p></div>
        <a class="access-add" href="{{ route('settings.users', ['account' => 'new']) }}">+ Tambah pengguna</a>
    </div>
    <section class="panel" aria-label="Daftar pengguna">
        <input id="account-search" type="search" placeholder="Cari nama, email, atau peran" aria-label="Cari pengguna">
        <div class="account-row account-heading" aria-hidden="true"><span>Pengguna</span><span>Peran</span><span>Akses</span><span>Status</span><span></span></div>
        @foreach($users as $user)
            <div class="account-row" data-user>
                <div><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div>
                <span>{{ $user->roleLabel() }}</span>
                <span>{{ $user->role === 'admin' ? 'Semua kamera' : count($user->camera_permissions ?? []).' izin kamera' }}
                    <small>{{ $user->role === 'admin' || $user->can_view_recordings ? 'Live View + Playback' : 'Live View' }}</small>
                </span>
                <span class="account-state {{ $user->is_active ? 'enabled' : '' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                <a class="access-link" href="{{ route('settings.users', ['account' => $user->id]) }}" aria-label="Edit akses {{ $user->name }}">Edit akses</a>
            </div>
        @endforeach
        <p id="no-accounts" hidden>Tidak ada pengguna yang cocok.</p>
    </section>
    <details class="panel audit-panel"><summary>Aktivitas keamanan terbaru</summary>
        <p class="help-text">50 aktivitas terakhir dalam WIB.</p>
        <div class="table-wrap"><table><thead><tr><th>Waktu (WIB)</th><th>Pengguna</th><th>Aktivitas</th><th>Target</th></tr></thead><tbody>
        @forelse($auditLogs as $entry)<tr><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at, 'UTC')->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}</td><td>{{ $entry->actor ?? 'Tamu / sesi berakhir' }}</td><td>{{ $entry->action }}</td><td>{{ $entry->target ?? '—' }}</td></tr>
        @empty<tr><td colspan="4">Belum ada aktivitas tercatat.</td></tr>@endforelse
        </tbody></table></div>
    </details>
@endif
</div>
@endsection
@section('scripts')
<script src="{{ asset('assets/user-access.js') }}?v=20261213" defer></script>
@endsection
