<?php
declare(strict_types=1);

namespace Sp\Core\Api;

use Sp\Core\Database\Database;

/**
 * REST API anahtarları. Anahtar yalnızca oluşturulduğunda bir kez gösterilir;
 * veritabanında SHA-256 özeti saklanır. Kapsamlar: "catalog:read",
 * "catalog:write", "orders:read"… "*" tümü.
 */
final class ApiAuth
{
    public function __construct(private Database $db)
    {
    }

    /**
     * @param list<string> $scopes
     * @return array{id: int, token: string}
     */
    public function create(string $name, array $scopes, int $rateLimit = 120): array
    {
        $token = 'sp_' . bin2hex(random_bytes(24));
        $id = $this->db->insert('api_keys', [
            'name' => $name,
            'token_prefix' => substr($token, 0, 10),
            'token_hash' => hash('sha256', $token),
            'scopes' => implode(' ', $scopes),
            'rate_limit' => $rateLimit,
            'active' => 1,
            'created_at' => $this->db->now(),
        ]);
        return ['id' => $id, 'token' => $token];
    }

    /** @return array<string, mixed>|null */
    public function authenticate(string $header): ?array
    {
        if (!preg_match('/^Bearer\s+(sp_[a-f0-9]{48})$/', trim($header), $m)) {
            return null;
        }
        $key = $this->db->first('SELECT * FROM api_keys WHERE token_hash = ? AND active = 1', [hash('sha256', $m[1])]);
        if ($key) {
            $this->db->update('api_keys', ['last_used_at' => $this->db->now()], ['id' => $key['id']]);
        }
        return $key;
    }

    /** @param array<string, mixed> $key */
    public function allows(array $key, string $scope): bool
    {
        $scopes = preg_split('/\s+/', (string) $key['scopes']) ?: [];
        if (in_array('*', $scopes, true) || in_array($scope, $scopes, true)) {
            return true;
        }
        // catalog:write, catalog:read'i de kapsar
        [$res] = explode(':', $scope);
        return str_ends_with($scope, ':read') && in_array($res . ':write', $scopes, true);
    }

    public function revoke(int $id): void
    {
        $this->db->update('api_keys', ['active' => 0], ['id' => $id]);
    }
}
