<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kartu yang tampil di satu permohonan: salinan komponen saat tampil, isian OPD, status (open/responded/closed). */
class CardInstance extends Model
{
    protected $guarded = [];

    protected $casts = ['components' => 'array', 'responses' => 'array', 'responded_at' => 'datetime', 'request_stage_id' => 'integer', 'card_id' => 'integer'];

    public function stage()
    {
        return $this->belongsTo(RequestStage::class, 'request_stage_id');
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    /** Berkas yang berlaku untuk satu isian unggah. Setelah perbaikan, berkas barunya tersimpan di formulir perbaikan (AnswerRepair). */
    public function file(string $key): ?Attachment
    {
        $id = $this->responses[$key]['attachment_id'] ?? null;

        return ($id ? $this->attachments->firstWhere('id', $id) ?? Attachment::where('service_request_id', $this->service_request_id)->find($id) : null)
            ?? $this->attachments->firstWhere('component_key', $key);
    }
}
