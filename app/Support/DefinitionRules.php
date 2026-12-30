<?php

namespace App\Support;

use App\Workflow\ComponentRules;
use App\Workflow\Flow\FlowTranslator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

/** Aturan bentuk definisi alur yang dikirim penyusun atau berasal dari berkas impor. Isi alurnya diperiksa DefinitionValidator. */
final class DefinitionRules
{
    /** @return array{0: array, 1: array, 2: array} aturan, pesan, dan nama isian */
    public static function for(mixed $definition): array
    {
        $flow = FlowTranslator::isFlow(is_array($definition) ? $definition : null);
        // Kartu layanan (penyusun tahap) dan formulir kotak OPD (penyusun alur) memakai aturan isian yang sama.
        $paths = $flow ? ['definition.flow.nodes.*.form', 'definition.flow.nodes.*.later'] : ['definition.phases.*.service_cards.*'];
        $rules = ['definition' => 'required|array'];
        $messages = $names = [];
        foreach ($paths as $p) {
            $rules += [$p.'.description' => 'nullable|string|max:2000', $p.'.components' => 'array', ...ComponentRules::rules($p.'.components.*', true)];
            if ($flow) {
                $rules[$p.'.components.*.label'] = 'nullable|string|max:1000'; // draf boleh belum lengkap; FlowRules menahan terbitnya
            }
            $messages += ComponentRules::messages($p.'.components.*');
            $names += [$p.'.title' => 'judul formulir', $p.'.components.*.label' => 'label isian'];
        }
        $rules += $flow
            ? ['definition.flow.nodes' => 'required|array|max:60', 'definition.flow.nodes.*.id' => 'required|alpha_dash|max:30',
                'definition.flow.nodes.*.kind' => 'required|in:start,opd,end,team,verif', 'definition.flow.edges' => 'nullable|array|max:200',
                'definition.flow.emergency' => 'nullable|boolean', 'definition.flow.nodes.*.form.key' => 'nullable|alpha_dash|max:60', 'definition.flow.nodes.*.auto' => 'nullable|boolean', 'definition.flow.nodes.*.new_phase' => 'nullable|boolean', 'definition.flow.front_forms' => 'nullable|boolean', 'definition.flow.nodes.*.phase_name' => 'nullable|string|max:120',
                'definition.flow.matched' => 'nullable|array|max:100', 'definition.flow.matched.*' => 'string|max:40',
                'definition.flow.notes' => 'nullable|array|max:20', 'definition.flow.notes.*.text' => 'nullable|string|max:500']
            : ['definition.phases' => 'required|array|min:1', 'definition.phases.*.items' => 'nullable|array', 'definition.phases.*.items.*' => 'integer',
                'definition.phases.*.service_cards' => 'nullable|array', 'definition.phases.*.service_cards.*.key' => 'required|alpha_dash|max:60',
                'definition.phases.*.service_cards.*.title' => 'required|string|max:200'];

        return [$rules, $messages, $names];
    }

    public static function validator(array $data): ValidatorInstance
    {
        return Validator::make($data, ...self::for($data['definition'] ?? null));
    }
}
