<?php
namespace Dayakesht\Services;

use RuntimeException;

/** Checks all writes and flushes; never treats a partial write as success. */
final class BackupStreamWriter
{
    private mixed $stream;

    public function __construct(mixed $stream)
    {
        if (!is_resource($stream) || get_resource_type($stream) !== 'stream') throw new RuntimeException('جریان پشتیبان معتبر نیست.');
        $this->stream = $stream;
    }

    public function write(string $data): void
    {
        $length = strlen($data);
        for ($offset = 0; $offset < $length;) {
            $written = @fwrite($this->stream, substr($data, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('نوشتن نسخه پشتیبان ناموفق بود.');
            $offset += $written;
        }
    }

    public function flush(): void
    {
        if (!@fflush($this->stream)) throw new RuntimeException('تکمیل نوشتن نسخه پشتیبان ناموفق بود.');
    }
}
