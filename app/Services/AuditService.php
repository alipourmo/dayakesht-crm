<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;

final class AuditService
{
    public function log(string $action, string $entityType, ?int $entityId = null, ?array $old = null, ?array $new = null, ?string $description = null): void
    {
        App::db()->insert('audit_logs', [
            'user_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $old ? json_encode($this->redact($old), JSON_UNESCAPED_UNICODE) : null,
            'new_values' => $new ? json_encode($this->redact($new), JSON_UNESCAPED_UNICODE) : null,
            'description' => $description,
            'ip_address' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
            'created_at' => now(),
        ]);
    }

    private function redact(array $values): array
    {
        foreach (array_keys($values) as $key) {
            if (preg_match('/password|token|secret|key/i', (string) $key)) {
                $values[$key] = '[hidden]';
            }
        }
        return $values;
    }
}
