<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function isAdministrator(): bool
    {
        return $this->is_active && $this->role === 'admin';
    }

    public function canViewCamera(string $cameraKey): bool
    {
        return $this->is_active && ($this->isAdministrator() || in_array($cameraKey, $this->camera_permissions ?? [], true));
    }

    public function canViewRecordings(): bool
    {
        return $this->is_active && ($this->isAdministrator() || $this->can_view_recordings);
    }

    public function roleLabel(): string
    {
        return ['admin' => 'Administrator IT', 'manager' => 'Manager', 'hrd' => 'HRD'][$this->role] ?? 'Akses terbatas';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'camera_permissions' => 'array',
            'can_view_recordings' => 'boolean',
        ];
    }
}
