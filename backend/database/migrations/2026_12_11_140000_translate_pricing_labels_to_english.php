<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Automatic price section labels (presets, day names, day ranges, "Other days (...)") used to be stored
// in Serbian. The code is now written in English, so they are stored in English and the frontend
// translates them on display. Labels the owner wrote themselves are left as they are.
return new class extends Migration
{
    private const PRESETS = [
        'Radni dani (pon–čet)' => 'Weekdays (Mon–Thu)',
        'Vikend (pet–ned)'     => 'Weekend (Fri–Sun)',
        'Svaki dan'            => 'Every day',
    ];

    private const FULL_DAYS = [
        'Ponedeljak' => 'Monday', 'Utorak' => 'Tuesday', 'Sreda' => 'Wednesday', 'Četvrtak' => 'Thursday',
        'Petak' => 'Friday', 'Subota' => 'Saturday', 'Nedelja' => 'Sunday',
    ];

    private const SHORT_DAYS = [
        'pon' => 'Mon', 'uto' => 'Tue', 'sre' => 'Wed', 'čet' => 'Thu', 'pet' => 'Fri', 'sub' => 'Sat', 'ned' => 'Sun',
    ];

    public function up(): void
    {
        $this->convert(self::PRESETS, self::FULL_DAYS, self::SHORT_DAYS, 'Ostali dani', 'Other days');
    }

    public function down(): void
    {
        $this->convert(array_flip(self::PRESETS), array_flip(self::FULL_DAYS), array_flip(self::SHORT_DAYS), 'Other days', 'Ostali dani');
    }

    private function convert(array $presets, array $fullDays, array $shortDays, string $otherFrom, string $otherTo): void
    {
        $dayList = function (string $text) use ($shortDays, $fullDays): ?string {
            $parts = preg_split('/(–|, )/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($parts as $i => $part) {
                if ($i % 2 === 1) continue;
                $mapped = $shortDays[$part] ?? $fullDays[$part] ?? null;
                if ($mapped === null) return null;
                $parts[$i] = $mapped;
            }
            return implode('', $parts);
        };

        DB::table('ad_pricing_rules')->whereNotNull('label')->orderBy('id')->each(function ($rule) use ($presets, $fullDays, $dayList, $otherFrom, $otherTo) {
            $label = $rule->label;
            $new = $presets[$label] ?? $fullDays[$label] ?? $dayList($label);

            if ($new === null && preg_match('/^' . preg_quote($otherFrom, '/') . ' \((.+)\)$/u', $label, $m)) {
                $inner = $dayList($m[1]);
                if ($inner !== null) $new = "$otherTo ($inner)";
            }

            if ($new !== null && $new !== $label) {
                DB::table('ad_pricing_rules')->where('id', $rule->id)->update(['label' => $new]);
            }
        });
    }
};
