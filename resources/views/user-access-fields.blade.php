<div class="access-fields">
    <label>Nama<input name="name" value="{{ $account?->name }}" maxlength="80" required autocomplete="off"></label>
    <label>Email<input type="email" name="email" value="{{ $account?->email }}" maxlength="190" required autocomplete="off"></label>
    <label>Peran<select name="role">@foreach(['manager' => 'Manager', 'hrd' => 'HRD', 'admin' => 'Administrator IT'] as $value => $label)<option value="{{ $value }}" @selected(($account?->role ?? 'manager') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Status<select name="is_active"><option value="1" @selected($account?->is_active ?? true)>Aktif</option><option value="0" @selected($account && !$account->is_active)>Nonaktif</option></select></label>
    <label>{{ $account ? 'Password baru (opsional)' : 'Password' }}<input type="password" name="password" minlength="12" maxlength="128" @required(!$account) autocomplete="new-password"></label>
    <label>Konfirmasi password<input type="password" name="password_confirmation" minlength="12" maxlength="128" @required(!$account) autocomplete="new-password"></label>
</div>
<p class="help-text">Password minimal 12 karakter. Administrator IT otomatis mendapat seluruh kamera dan rekaman.</p>
<fieldset class="camera-access"><legend>Kamera yang diizinkan</legend>
    @foreach($cameraOptions as $key => $label)
    <label class="checkbox-label"><input type="checkbox" name="camera_permissions[]" value="{{ $key }}" @checked(in_array($key, $account?->camera_permissions ?? [], true))>{{ $label }}</label>
    @endforeach
</fieldset>
<input type="hidden" name="can_view_recordings" value="0">
<label class="checkbox-label"><input type="checkbox" name="can_view_recordings" value="1" @checked($account?->can_view_recordings)>Izinkan membuka rekaman dan arsip kamera yang ditugaskan</label>
