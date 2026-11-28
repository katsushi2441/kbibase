<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
        ];
    }

    /**
     * 管理画面に入れる人。config/kbibase.php の admin_emails（.env の KBIBASE_ADMIN_EMAILS）に載っているメールアドレスだけ（2026-11-28）。
     * 本番（APP_ENV=production）では、これが無いと Filament はだれも入れない（403）。
     */
    public function canAccessPanel(Panel $panel): bool
    {
        $allowed = array_map('strtolower', (array) config('kbibase.admin_emails', []));
        if (config('kbibase.demo')) {
            $allowed[] = strtolower((string) config('kbibase.demo_email'));   // 公開デモのログイン
        }
        return in_array(strtolower($this->email), $allowed, true);
    }
}
