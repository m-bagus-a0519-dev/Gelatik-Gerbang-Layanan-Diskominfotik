<?php

namespace App\Http\Requests;

use Illuminate\Http\Request;

/** Isian kiriman tim per kunci hasil kerja: berkas, tautan, dan/atau tulisan. Dipakai selesai langkah, selesai bagian, dan pengganti. */
final class StageOutputInput
{
    public static function rules(): array
    {
        return ['outputs' => 'array', 'outputs.*' => 'file|max:'.config('portal.max_upload_kb'),
            'output_links' => 'array', 'output_links.*' => 'nullable|url:http,https|max:2000',
            'output_texts' => 'array', 'output_texts.*' => 'nullable|string|max:4000'];
    }

    /** @return array<string, array{file?: \Illuminate\Http\UploadedFile, link?: string, text?: string}> */
    public static function given(Request $request): array
    {
        $out = [];
        foreach (['file' => $request->file('outputs', []), 'link' => $request->input('output_links', []), 'text' => $request->input('output_texts', [])] as $kind => $values) {
            foreach (array_filter($values ?? [], fn ($v) => filled($v)) as $key => $v) {
                $out[$key][$kind] = $v;
            }
        }

        return $out;
    }
}
