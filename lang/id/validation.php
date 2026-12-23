<?php

/*
| Pesan validasi bahasa Indonesia (temuan uji UA-10). Hanya aturan yang dipakai portal; aturan lain jatuh ke
| bahasa Inggris bawaan Laravel. Nama kolom diambil dari bagian "attributes" di bawah atau dari nama kolom.
*/
return [
    'accepted' => ':Attribute harus disetujui.',
    'alpha_dash' => ':Attribute hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
    'array' => ':Attribute harus berupa daftar.',
    'boolean' => ':Attribute harus bernilai ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'date' => ':Attribute bukan tanggal yang sah.',
    'distinct' => ':Attribute tidak boleh ganda.',
    'email' => ':Attribute harus berupa alamat email yang sah.',
    'enum' => ':Attribute yang dipilih tidak sah.',
    'exists' => ':Attribute yang dipilih tidak ditemukan.',
    'file' => ':Attribute harus berupa berkas.',
    'gte' => ['numeric' => ':Attribute harus lebih besar atau sama dengan :value.'],
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak sah.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'max' => [
        'array' => ':Attribute paling banyak :max butir.',
        'file' => ':Attribute paling besar :max kilobita.',
        'numeric' => ':Attribute paling besar :max.',
        'string' => ':Attribute paling banyak :max karakter.',
    ],
    'mimes' => ':Attribute harus berupa berkas berjenis: :values.',
    'min' => [
        'array' => ':Attribute paling sedikit :min butir.',
        'file' => ':Attribute paling kecil :min kilobita.',
        'numeric' => ':Attribute paling kecil :min.',
        'string' => ':Attribute paling sedikit :min karakter.',
    ],
    'numeric' => ':Attribute harus berupa angka.',
    'regex' => 'Format :attribute tidak sah.',
    'required' => ':Attribute wajib diisi.',
    'required_if' => ':Attribute wajib diisi bila :other adalah :value.',
    'required_with' => ':Attribute wajib diisi bila :values diisi.',
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah dipakai.',
    'uploaded' => ':Attribute gagal diunggah.',
    'url' => ':Attribute harus berupa tautan yang sah.',

    'attributes' => [
        'name' => 'nama', 'email' => 'email', 'password' => 'kata sandi', 'role' => 'jenis akun', 'title' => 'jabatan',
        'opd_id' => 'OPD', 'reason' => 'alasan', 'title_request' => 'judul permohonan', 'file' => 'berkas', 'link' => 'tautan',
        'description' => 'keterangan', 'code' => 'kode', 'sk_number' => 'nomor SK', 'sk_date' => 'tanggal SK', 'message' => 'pesan',
    ],
];
