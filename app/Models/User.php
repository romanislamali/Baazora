<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Notifications\ResetStorePassword;
use App\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** A store's owner, staff member or customer. The same email may exist in several stores. */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, Notifiable;

    protected $attributes = ['role' => 'customer', 'permissions' => '[]'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'permissions' => AsEnumCollection::of(Permission::class),
        ];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => self::normalizeEmail($value));
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function canAccessAdmin(): bool
    {
        return in_array($this->role, [UserRole::Owner, UserRole::Staff], true);
    }

    public function hasPermission(Permission $permission): bool
    {
        return match ($this->role) {
            UserRole::Owner => true,
            UserRole::Staff => $this->permissions->contains($permission),
            UserRole::Customer => false,
        };
    }

    /** Where to go after logging in. */
    public function homeUrl(): string
    {
        return route($this->canAccessAdmin() ? 'admin.dashboard' : 'account');
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetStorePassword($this, $token));
    }
}
