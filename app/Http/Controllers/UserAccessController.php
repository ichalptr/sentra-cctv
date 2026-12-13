<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CameraAccess;
use App\Support\NvrRegistry;
use App\Support\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserAccessController extends Controller
{
    public function index(Request $request, NvrRegistry $registry): View
    {
        if ($request->has('account')) {
            $id = $request->query('account');
            abort_unless(is_string($id) && ($id === 'new' || ctype_digit($id)), 404);

            return view('users', [
                'editing' => true,
                'account' => $id === 'new' ? null : User::findOrFail($id),
                'groups' => collect($registry->channels())->groupBy('nvr'),
            ]);
        }

        return view('users', [
            'users' => User::orderBy('name')->get(),
            'editing' => false,
            'auditLogs' => DB::table('security_audit_logs')->leftJoin('users', 'users.id', '=', 'security_audit_logs.user_id')
                ->select('security_audit_logs.*', 'users.name as actor')->orderByDesc('security_audit_logs.id')->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = new User;
        $user->forceFill($data)->save();
        SecurityAudit::record('user.created', (string) $user->id);

        return redirect()->route('settings.users')->with('status', 'Akun dibuat. Sampaikan kredensial melalui saluran internal yang aman, bukan chat publik.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        if ($request->user()->is($user) && ($data['role'] !== 'admin' || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat menonaktifkan atau menurunkan peran akun sendiri.']);
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        DB::transaction(function () use ($data, $user): void {
            $user->forceFill($data)->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            SecurityAudit::record('user.access_updated', (string) $user->id);
        });
        if ($request->user()->is($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Akun Anda diperbarui. Silakan masuk kembali.');
        }

        return redirect()->route('settings.users')->with('status', 'Akses diperbarui dan sesi Laravel pengguna dicabut. Jika pengguna memakai akun gateway terpisah, cabut atau ubah juga akses di gateway.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $visible = array_keys(CameraAccess::catalog());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'max:128', 'confirmed'],
            'role' => ['required', Rule::in(['admin', 'manager', 'hrd'])],
            'is_active' => ['required', 'boolean'],
            'can_view_recordings' => ['required', 'boolean'],
            'camera_permissions' => ['sometimes', 'array', 'max:200'],
            'camera_permissions.*' => ['string', 'distinct', Rule::in($visible)],
        ]);
        $hidden = array_diff($user?->camera_permissions ?? [], $visible);
        $data['camera_permissions'] = array_values(array_unique(array_merge($data['camera_permissions'] ?? [], $hidden)));

        return $data;
    }
}
