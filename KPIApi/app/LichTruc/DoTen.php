<?php

namespace App\LichTruc;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Dò tên ghi trong lịch trực ra nhân viên: tên ngắn ("HIẾU", "MỸ CHI", "B. NGỌC"), họ tên đầy đủ, hoặc chữ đọc từ ảnh bị sai vài nét.
 * Trùng tên thì ưu tiên người có trong nhóm trực của loại đó; vẫn không rõ thì để trống cho người dùng chọn.
 */
final class DoTen
{
    /** @var array<int, array{plain: list<string>, accented: list<string>}> */
    private array $forms = [];

    /**
     * @param  Collection  $people  có id, name, nickname
     * @param  array<string, list<list<int>>>  $groups  nhóm trực của từng loại
     */
    public function __construct(Collection $people, private readonly array $groups)
    {
        foreach ($people as $p) {
            $words = explode(' ', Str::upper(Str::squish($p->name)));
            $last = end($words);
            $middle = count($words) > 2 ? $words[count($words) - 2] : null;
            $forms = [$last, implode(' ', $words)];
            if ($middle) {
                array_push($forms, "{$middle} {$last}", mb_substr($middle, 0, 1).$last);
            }
            $p->nickname && $forms[] = Str::upper($p->nickname);
            $this->forms[$p->id] = ['plain' => array_values(array_unique(array_map(self::plain(...), $forms))), 'accented' => array_map(self::letters(...), $forms)];
        }
    }

    /**
     * @param  list<string>  $texts  các cách đọc của cùng một tên
     * @return array{employee_id: int|null, sure: bool}
     */
    public function match(string $role, array $texts): array
    {
        $texts = array_values(array_filter(array_map(fn ($t) => self::withoutTitle($t, $role), $texts), fn ($t) => mb_strlen(self::letters($t)) >= 2));
        $inGroup = array_flip(array_merge([], ...$this->groups[$role] ?? []));
        $read = array_unique(array_map(self::plain(...), $texts));
        $accented = array_map(self::letters(...), $texts);
        $scores = $likeness = [];
        foreach ($this->forms as $id => $forms) {
            $best = 0;
            foreach ($read as $text) {
                foreach ($forms['plain'] as $form) {
                    $best = max($best, 1 - levenshtein($text, $form) / max(strlen($text), strlen($form)));
                }
            }
            // Người ngoài nhóm trực phải gần như đúng hẳn, để tên lạ không bị gán cho người khác.
            if ($best >= (isset($inGroup[$id]) ? 0.65 : 0.85)) {
                $likeness[$id] = $best;
                $scores[$id] = $best + (isset($inGroup[$id]) ? 0.2 : 0) + (array_intersect($accented, $forms['accented']) ? 0.1 : 0);
            }
        }
        arsort($scores);
        [$first, $second] = [...array_values($scores), 0, 0];
        if (! $scores || $first - $second < 0.05) {
            return ['employee_id' => null, 'sure' => false];
        }
        $id = array_key_first($scores);

        return ['employee_id' => $id, 'sure' => $likeness[$id] === 1 || $likeness[$id] === 1.0];
    }

    /** Ô có một tên không đọc được: nếu những người còn lại cùng một nhóm và nhóm chỉ còn một người thì là người đó. */
    public function missing(string $role, array $others): ?int
    {
        $left = [];
        foreach ($others ? $this->groups[$role] ?? [] : [] as $group) {
            array_diff($others, $group) || $left[] = array_values(array_diff($group, $others));
        }

        return count($left) === 1 && count($left[0]) === 1 && isset($this->forms[$left[0][0]]) ? $left[0][0] : null;
    }

    /** Chữ ghi chú, không phải tên người. */
    public static function isNote(string $text): bool
    {
        return in_array(Str::upper(Str::ascii(self::letters($text))), ['NGHI', 'NGHIBU', 'TRONG', 'LE'], true);
    }

    private static function withoutTitle(string $text, string $role): string
    {
        $text = Str::squish($text);
        $text = preg_replace('/^(B\W?\s?S|[ĐD]D|KTV|YS|CN)(?=[\W\s])[\W\s]*/iu', '', $text) ?? $text;

        return in_array($role, ['leader', 'specialist'], true) ? preg_replace('/^B\.?S(?=\p{L}{3})/iu', '', $text) ?? $text : $text;
    }

    private static function letters(string $text): string
    {
        return Str::upper(preg_replace('/[^\p{L}\d]+/u', '', $text) ?? '');
    }

    /** Bỏ dấu, và gộp các chữ mà bộ đọc ảnh hay lẫn. */
    private static function plain(string $text): string
    {
        return strtr(Str::upper(Str::ascii(self::letters($text))), ['V' => 'U', '1' => 'I', '0' => 'O']);
    }
}
