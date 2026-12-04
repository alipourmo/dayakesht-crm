<?php
namespace Dayakesht\Controllers;

use Dayakesht\Services\AttachmentService;
use Dayakesht\Services\AuditService;

final class SettingController extends Controller
{
    public function index(): void
    {
        $settings = [];
        foreach ($this->db()->select('SELECT * FROM settings') as $row) $settings[$row['setting_key']] = $row['setting_value'];
        $this->view('settings/index', ['title' => 'تنظیمات سامانه', 'settings' => $settings]);
    }

    public function update(): void
    {
        $keys = ['company_legal_name','company_registration_no','company_national_id','company_address','company_phone','invoice_footer','check_reminder_days','commission_default_policy','notification_channels'];
        $old = [];
        foreach ($keys as $key) {
            $value = trim((string) ($_POST[$key] ?? ''));
            if ($key === 'commission_default_policy' && !in_array($value, ['collection','invoice'], true)) $value = 'collection';
            if ($key === 'check_reminder_days') $value = implode(',', array_filter(array_map('intval', explode(',', en_number($value))), fn($v) => $v >= 0));
            $old[$key] = $value;
            $this->db()->execute('INSERT INTO settings (setting_key,setting_value,updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)', [$key, $value, now()]);
        }
        if (!empty($_FILES['company_logo'])) {
            $attachmentId = (new AttachmentService())->store($_FILES['company_logo'], 'setting', 0);
            if ($attachmentId) $this->db()->execute("INSERT INTO settings (setting_key,setting_value,updated_at) VALUES ('company_logo_attachment',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)", [$attachmentId, now()]);
        }
        (new AuditService())->log('update', 'settings', null, null, $old, 'تغییر تنظیمات سامانه');
        $this->success('تنظیمات ذخیره شد.', 'settings');
    }
}
