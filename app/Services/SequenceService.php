<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use RuntimeException;

final class SequenceService
{
    public function next(string $name, ?string $date = null): string
    {
        $db = App::db();
        $sequence = $db->one('SELECT * FROM document_sequences WHERE name = ? FOR UPDATE', [$name]);
        if (!$sequence) {
            throw new RuntimeException('دنباله سند تعریف نشده است: ' . $name);
        }
        $number = (int) $sequence['current_number'] + 1;
        $db->execute('UPDATE document_sequences SET current_number = ? WHERE name = ?', [$number, $name]);
        $year = $date ? substr($date, 0, 4) : date('Y');
        return $sequence['prefix'] . $year . '-' . str_pad((string) $number, (int) $sequence['padding'], '0', STR_PAD_LEFT);
    }
}
