<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Services\AttachmentAccessPolicy;

final class AttachmentController extends Controller
{
    public function download(int $id): void
    {
        $file = $this->db()->one('SELECT * FROM attachments WHERE id=?', [$id]);
        if (!$file) { http_response_code(404); exit('Not found'); }
        if (!AttachmentAccessPolicy::allows((string) $file['entity_type'], [Auth::class, 'can'])) {
            http_response_code(403);
            exit('Forbidden');
        }
        if ($file['entity_type'] === 'laboratory_result' && !$this->db()->value('SELECT id FROM laboratory_results WHERE id = ?', [$file['entity_id']])) {
            http_response_code(404);
            exit('Not found');
        }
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
