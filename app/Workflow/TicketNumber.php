<?php

namespace App\Workflow;

use App\Models\ServiceRequest;
use App\Models\SiteSetting;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Membuat nomor tiket berurutan per bulan: KOMINFOTIK-2612-0001. Tiket lama tetap memakai awalan saat dibuat. */
class TicketNumber
{
    /**
     * Membuat dan mengirim permohonan sebagai satu kesatuan: bila gagal, tidak ada draf tersisa. Bila nomor tiketnya
     * keburu dipakai kiriman lain yang bersamaan, diulang sekali dengan nomor berikutnya.
     */
    public static function transaction(Closure $create): mixed
    {
        try {
            return DB::transaction($create);
        } catch (UniqueConstraintViolationException $e) {
            throw_unless(str_contains($e->getMessage(), 'ticket_no'), $e);

            return DB::transaction($create);
        }
    }

    public static function prefix(): string
    {
        return SiteSetting::read('ticket_prefix', config('workflow.ticket_prefix'));
    }

    public function next(): string
    {
        $prefix = self::prefix().'-'.now()->format('ym').'-';
        $last = ServiceRequest::where('ticket_no', 'like', $prefix.'%')->max('ticket_no');
        $n = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
