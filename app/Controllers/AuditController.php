<?php
namespace Dayakesht\Controllers;

final class AuditController extends Controller
{
    public function index(): void
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['entity_type'])) { $where[] = 'al.entity_type=?'; $params[] = $_GET['entity_type']; }
        if (!empty($_GET['user_id'])) { $where[] = 'al.user_id=?'; $params[] = $_GET['user_id']; }
        $logs = $this->db()->select('SELECT al.*, u.name user_name FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id WHERE '.implode(' AND ',$where).' ORDER BY al.id DESC LIMIT 300', $params);
        $this->view('audit/index', ['title' => 'سوابق فعالیت کاربران', 'logs' => $logs, 'users' => $this->db()->select('SELECT id,name FROM users ORDER BY name')]);
    }
}
