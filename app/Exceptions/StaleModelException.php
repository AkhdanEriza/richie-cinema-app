<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class StaleModelException extends RuntimeException
{
    public static function default(): self
    {
        $translated = __('messages.conflict.stale_data');
        $message = is_string($translated) && $translated !== 'messages.conflict.stale_data'
            ? $translated
            : 'Data telah diubah pengguna lain, muat ulang halaman.';

        return new self($message);
    }
}
