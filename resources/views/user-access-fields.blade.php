@php
    $role = old('role', $account?->role ?? 'manager');
    $active = (bool) old('is_active', $account?->is_active ?? true);
    $selected = session()->hasOldInput() ? (array) old('camera_permissions', []) : ($account?->camera_permissions ?? []);
@endphp
<section class="panel">
    <h3>Data akun</h3>
    <div class="access-fields">
        <label>Nama<input name="name" value="{{ old('name', $account?->name) }}" maxlength="80" required autocomplete="off"></label>
        <label>Email<input type="email" name="email" value="{{ old('email', $account?->email) }}" maxlength="190" required autocomplete="off"></label>
        <label>Peran<select name="role">@foreach(['manager' => 'Manager', 'hrd' => 'HRD', 'admin' => 'Administrator IT'] as $value => $label)<option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>@endforeach</select></label>
        <label>Status<select name="is_active"><option value="1" @selected($active)>Aktif</option><option value="0" @selected(!$active)>Nonaktif</option></select></label>
    </div>
    <details class="change-password" @if(!$account || $errors->has('password')) open @endif>
        <summary>{{ $account ? 'Ganti password (opsional)' : 'Password akun' }}</summary>
        <div class="access-fields">
            <label>Password · minimal 12 karakter<input type="password" name="password" minlength="12" maxlength="128" @required(!$account) autocomplete="new-password"></label>
            <label>Konfirmasi password<input type="password" name="password_confirmation" minlength="12" maxlength="128" autocomplete="new-password"></label>
        </div>
    </details>
</section>
<section class="panel">
    <div class="permission-title"><h3>Akses kamera</h3><span id="selected-camera-count" aria-live="polite"></span></div>
    <p id="admin-note" class="help-text" hidden>Administrator IT memiliki akses ke semua kamera dan rekaman.</p>
    <div id="permission-options">
        <input type="hidden" name="can_view_recordings" value="0">
        <label class="recording-check"><input type="checkbox" name="can_view_recordings" value="1" @checked(old('can_view_recordings', $account?->can_view_recordings))> Izinkan Playback untuk kamera yang dipilih</label>
        @if($groups->isNotEmpty())
            <div class="permission-filters">
                <input type="search" id="permission-query" placeholder="Cari area, nama kamera, atau D1" aria-label="Cari kamera">
                <select id="permission-nvr" aria-label="Filter perangkat">
                    <option value="">Semua NVR</option>
                    @foreach($groups as $id => $channels)
                        <option value="{{ $id }}">{{ $channels->first()['nvrName'] }}</option>
                    @endforeach
                </select>
                <button type="button" id="filter-selected" aria-pressed="false">Hanya terpilih</button>
                <button type="button" id="clear-permission-filters">Reset filter</button>
            </div>
            <div class="permission-list">
                @foreach($groups as $id => $channels)
                    <section data-recorder="{{ $id }}">
                        <div class="permission-group">
                            <strong>{{ $channels->first()['nvrName'] }}</strong>
                            <small data-count></small>
                            <label><input type="checkbox" data-all> Pilih semua yang tampil</label>
                        </div>
                        <div class="permission-cameras">
                            @foreach($channels as $channel)
                                <label>
                                    <input type="checkbox" name="camera_permissions[]" value="{{ $channel['id'] }}" @checked(in_array($channel['id'], $selected, true))>
                                    <span class="channel-code">D{{ $channel['channel'] }}</span>
                                    <span>{{ $channel['alias'] !== '' ? $channel['alias'] : 'Kamera '.$channel['channel'] }}
                                        <small>{{ $channel['area'] !== '' ? $channel['area'] : 'Tanpa area' }}</small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </section>
                @endforeach
                <p id="no-permissions" hidden>Tidak ada kamera yang sesuai dengan filter.</p>
            </div>
        @else
            <p class="help-text">Belum ada kamera aktif. <a class="access-link" href="{{ route('settings.nvr') }}">Atur perangkat NVR</a></p>
        @endif
    </div>
</section>
