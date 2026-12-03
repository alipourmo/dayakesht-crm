<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;

final class AttachmentController extends Controller
{
    public function download(int $id): void
    {
        $file = $this->db()->one('SELECT * FROM attachments WHERE id=?', [$id]);
        if (!$file) { http_response_code(404); exit('Not found'); }
        $permissions = ['farm' => 'farms.view', 'farm_activity' => 'farms.view', 'expense' => 'expenses.view', 'check' => 'checks.view', 'setting' => 'settings.manage'];
        $permission = $permissions[$file['entity_type']] ?? null;
        if ($permission && !Auth::can($permission)) { http_response_code(403); exit('Forbidden'); }
        $base = realpath(dirname(__DIR__, 2) . '/storage/private-uploads');
        $path = realpath(dirname(__DIR__, 2) . '/storage/private-uploads/' . $file['stored_name']);
        if (!$base || !$path || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) { http_response_code(404); exit('Not found'); }
        header('Content-Type: ' . $file['mime_type']);
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace(['"',"\r","\n"], '', $file['original_name']) . '"');
        readfile($path);
        exit;
    }
}
