@extends('settings-shell')
@section('settings-content')
<div class="settings-access"><h2>Pengguna &amp; akses</h2>
    <p class="form-note">Administrator IT memiliki akses penuh. HRD dan Manager hanya dapat melihat kamera yang dicentang. Izin rekaman diberikan terpisah. Pengaturan ini berlaku di Sentra; akses langsung gateway harus diamankan oleh teknisi.</p>
    <section class="panel"><h2>Tambah pengguna</h2>
        <form method="post" action="{{ route('users.store') }}">@csrf
            @include('user-access-fields', ['account' => null])
            <button class="primary">Buat akun</button>
        </form>
    </section>
    <section class="panel"><h2>Akun terdaftar <small>({{ $users->count() }})</small></h2>
        @foreach($users as $account)
        <details><summary>{{ $account->name }} · {{ $account->roleLabel() }} <small>{{ $account->is_active ? 'Aktif' : 'Nonaktif' }}</small></summary>
            <form method="post" action="{{ route('users.update', $account) }}">@csrf @method('PATCH')
                @include('user-access-fields', ['account' => $account])
                <p class="help-text">Menyimpan perubahan akan mengakhiri sesi Sentra pengguna ini. Kosongkan password jika tidak ingin menggantinya.</p>
                <button class="primary">Simpan akses</button>
            </form>
        </details>
        @endforeach
    </section>
    <section class="panel"><h2>Aktivitas keamanan terbaru</h2><p class="help-text">50 aktivitas terakhir. Password, token, dan isi formulir tidak dicatat.</p>
        <div class="table-wrap"><table><thead><tr><th>Waktu (WIB)</th><th>Pengguna</th><th>Aktivitas</th><th>Target</th></tr></thead><tbody>
        @forelse($auditLogs as $entry)<tr><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at, 'UTC')->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}</td><td>{{ $entry->actor ?? 'Tamu / sesi berakhir' }}</td><td>{{ $entry->action }}</td><td>{{ $entry->target ?? '—' }}</td></tr>
        @empty<tr><td colspan="4">Belum ada aktivitas tercatat.</td></tr>@endforelse
        </tbody></table></div>
    </section>
</div>
@endsection
