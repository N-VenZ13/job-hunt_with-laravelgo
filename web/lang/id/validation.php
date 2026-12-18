<?php

// Only the rules this app uses. Anything missing falls back to the English
// messages that ship with Laravel (APP_FALLBACK_LOCALE=en).
return [
    'boolean' => ':Attribute harus bernilai ya atau tidak.',
    'date_format' => ':Attribute harus berupa tanggal yang valid.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'max' => [
        'string' => ':Attribute maksimal :max karakter.',
    ],
    'min' => [
        'string' => ':Attribute minimal :min karakter.',
    ],
    'required' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah terdaftar.',
    'url' => ':Attribute harus berupa tautan yang diawali http:// atau https://.',

    'attributes' => [
        'name' => 'nama',
        'email' => 'email',
        'password' => 'password',
    ],
];
