<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkspaceProfile
{
    private readonly string $path;

    public readonly string $defaultName;

    public function __construct(Request $request)
    {
        $account = $request->attributes->get('inventory_account');
        $username = $request->session()->get('inventory_username') ?: config('inventory.admin_username');
        $this->defaultName = $account?->name ?: $username;
        $this->path = $account
            ? self::userPath($account)
            : 'profiles/admin-'.hash('sha256', $username).'.json';
    }

    private static function userPath(User $account): string
    {
        return 'profiles/user-'.hash('sha256', $account->id.'|'.$account->getRawOriginal('created_at')).'.json';
    }

    public static function forget(User $account): void
    {
        Storage::disk('local')->delete(self::userPath($account));
    }

    public function read(): array
    {
        $disk = Storage::disk('local');
        $settings = $disk->fileExists($this->path) ? $disk->json($this->path) : null;
        $name = $settings['name'] ?? $this->defaultName;
        $words = str_replace(['-', '_', '.'], ' ', $name);

        return [
            'name' => $name,
            'initials' => mb_substr(Str::initials($words, true), 0, 2) ?: mb_substr($name, 0, 1),
            'photo' => $settings['photo'] ?? null,
            'area' => $settings['area'] ?? '',
            'reading' => $settings['reading'] ?? 'standard',
            'indicators' => $settings['indicators'] ?? 'all',
            'expiry_days' => $settings['expiry_days'] ?? 30,
            'hidden_columns' => $settings['hidden_columns'] ?? [],
            'days' => $settings['days'] ?? 7,
        ];
    }

    public function save(?string $name, ?UploadedFile $photo, bool $remove, array $preferences = []): bool
    {
        $current = $this->read();
        $thumbnail = $photo ? base64_encode($photo->get()) : null;
        if (! $photo && ! $remove) {
            $thumbnail = $current['photo'];
        }

        // Store only overrides so changes to the registered name still reach the header.
        $settings = [
            'name' => $name === $this->defaultName ? null : $name,
            'photo' => $thumbnail,
            'area' => array_key_exists('area', $preferences) ? (string) $preferences['area'] : $current['area'],
            'reading' => $preferences['reading'] ?? $current['reading'],
            'indicators' => $preferences['indicators'] ?? $current['indicators'],
            'expiry_days' => (int) ($preferences['expiry_days'] ?? $current['expiry_days']),
            'hidden_columns' => isset($preferences['columns_present']) ? ($preferences['hidden_columns'] ?? []) : $current['hidden_columns'],
            'days' => (int) ($preferences['days'] ?? $current['days']),
        ];

        $disk = Storage::disk('local');

        return ! $settings['hidden_columns'] && $settings['expiry_days'] === 30
            && $settings['indicators'] === 'all' && $settings['name'] === null && $settings['photo'] === null && $settings['area'] === '' && $settings['days'] === 7 && $settings['reading'] === 'standard'
            ? $disk->delete($this->path)
            : $disk->put($this->path, json_encode($settings, JSON_THROW_ON_ERROR), 'private');
    }
}
