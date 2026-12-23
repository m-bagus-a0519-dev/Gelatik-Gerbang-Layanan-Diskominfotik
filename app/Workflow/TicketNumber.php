<?php

namespace App\Workflow;

use App\Models\ServiceRequest;

/** Membuat nomor tiket berurutan per bulan: SPBE-2612-0001. */
class TicketNumber
{
    public function next(): string
    {
        $prefix = config('workflow.ticket_prefix').'-'.now()->format('ym').'-';
        $last = ServiceRequest::where('ticket_no', 'like', $prefix.'%')->max('ticket_no');
        $n = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
