<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Keluaran satu tahap tim (mis. laporan uji keamanan): berkas, tautan, atau tulisan yang dikirim saat tahap selesai.
 * Kiriman yang diganti tetap tersimpan dengan replaced_at; tulisan hanya untuk tim, tidak pernah tampil ke OPD.
 * Dibaca tahap berikutnya yang membutuhkannya; keluaran bertanda lampiran resmi ikut hasil resmi fase.
 */
class StageOutput extends Model
{
    protected $guarded = [];

    protected $casts = ['official' => 'boolean', 'request_stage_id' => 'integer', 'result_id' => 'integer', 'replaced_at' => 'datetime'];

    public function stage()
    {
        return $this->belongsTo(RequestStage::class, 'request_stage_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
