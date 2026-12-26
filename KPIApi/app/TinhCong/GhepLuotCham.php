<?php

namespace App\TinhCong;

/** Ghép lượt chấm vào các mốc vào, ra. Lượt không rõ thuộc mốc nào thì trả về để người xem, không tự đoán. */
final readonly class GhepLuotCham
{
    /** @param  array<string, int>  $rules */
    public function __construct(private array $rules) {}

    /**
     * @param  list<array{start: int, end: int, sessions: array}>  $blocks  xếp theo giờ, không chồng nhau
     * @param  list<int>  $punches  phút của từng lượt chấm
     * @return array{blocks: list<array>, review: list<int>} mỗi khối có thêm in, out (phút chấm hoặc null), in_shared, out_shared
     */
    public function match(array $blocks, array $punches): array
    {
        [$marks, $blocks] = $this->marks($blocks);
        sort($punches);

        $near = array_fill(0, count($marks), []);
        $far = [];
        $current = 0;
        foreach (array_unique($punches) as $punch) {
            // Ranh giới giữa hai mốc là điểm chính giữa; đúng điểm giữa thì thuộc mốc sau.
            while (isset($marks[$current + 1]) && 2 * $punch >= $marks[$current]['at'] + $marks[$current + 1]['at']) {
                $current++;
            }
            if ($marks && abs($punch - $marks[$current]['at']) <= $this->rules['match_window']) {
                $near[$current][] = $punch;
            } else {
                $far[] = $punch;
            }
        }

        $near = $this->splitBreaks($marks, $near);

        $extra = [];
        foreach ($marks as $i => $mark) {
            $marks[$i]['punch'] = $this->pick($mark, $near[$i]);
            array_push($extra, ...array_filter($near[$i], fn ($p) => $p !== $marks[$i]['punch']));
        }
        foreach ($blocks as $i => $block) {
            [$in, $out] = [$marks[$block['in_mark']], $marks[$block['out_mark']]];
            unset($blocks[$i]['in_mark'], $blocks[$i]['out_mark']);
            $blocks[$i] += ['in' => $in['punch'], 'out' => $out['punch'], 'in_shared' => $in['type'] === 'both', 'out_shared' => $out['type'] === 'both'];
        }

        return ['blocks' => $blocks, 'review' => $this->review($blocks, $far, $extra)];
    }

    /** Hai khối liền nhau dùng chung một mốc: vừa là ra khối trước, vừa là vào khối sau. */
    private function marks(array $blocks): array
    {
        $marks = [];
        foreach ($blocks as $i => $block) {
            $last = count($marks) - 1;
            if ($last >= 0 && $marks[$last]['at'] === $block['start']) {
                $marks[$last]['type'] = 'both';
            } else {
                $marks[] = ['at' => $block['start'], 'type' => 'in'];
            }
            $blocks[$i]['in_mark'] = count($marks) - 1;
            $marks[] = ['at' => $block['end'], 'type' => 'out'];
            $blocks[$i]['out_mark'] = count($marks) - 1;
        }

        return [$marks, $blocks];
    }

    /**
     * Nghỉ giữa hai buổi: cả lượt ra và lượt vào có thể rơi về cùng một phía của điểm giữa (ra muộn, hoặc vào lại sớm).
     * Khi một mốc trống mà mốc kia có từ hai lượt cách nhau rõ ràng thì lượt đầu là ra, lượt cuối là vào.
     */
    private function splitBreaks(array $marks, array $near): array
    {
        for ($i = 0; $i < count($marks) - 1; $i++) {
            if ($marks[$i]['type'] !== 'out' || $marks[$i + 1]['type'] === 'out' || (bool) $near[$i] === (bool) $near[$i + 1]) {
                continue;
            }
            $all = [...$near[$i], ...$near[$i + 1]];
            [$out, $in] = [$all[0], end($all)];
            if ($in - $out > $this->rules['repeat_minutes'] && $in - $marks[$i]['at'] > 0
                && abs($out - $marks[$i]['at']) <= $this->rules['match_window'] && abs($in - $marks[$i + 1]['at']) <= $this->rules['match_window']) {
                $near[$i] = array_slice($all, 0, -1);
                $near[$i + 1] = [$in];
                // Lượt ở giữa, nếu có, thuộc về lượt ra gần nhất chỉ khi chấm lặp; còn lại để người xem.
                $near[$i] = array_values(array_filter($near[$i], fn ($p) => $p - $out <= $this->rules['repeat_minutes']));
            }
        }

        return $near;
    }

    /** Vào lấy lượt đầu, ra lấy lượt cuối, chuyển buổi lấy lượt gần mốc nhất. */
    private function pick(array $mark, array $punches): ?int
    {
        if (! $punches) {
            return null;
        }
        if ($mark['type'] === 'both') {
            usort($punches, fn ($a, $b) => abs($a - $mark['at']) <=> abs($b - $mark['at']));
        }

        return $mark['type'] === 'out' ? end($punches) : $punches[0];
    }

    /** @return list<int> */
    private function review(array $blocks, array $far, array $extra): array
    {
        $review = [];
        foreach ($far as $punch) {
            // Lượt giữa ngày của người chấm 2 lượt là thừa, không phải bất thường.
            $spare = array_filter($blocks, fn ($b) => count($b['sessions']) > 1 && $b['in'] !== null && $b['out'] !== null
                && $punch > $b['in'] && $punch < $b['out']);
            $spare || $review[] = $punch;
        }
        foreach ($extra as $punch) {
            // Khối đang thiếu một lượt mà lại có lượt thừa: có thể đã ghép nhầm vào với ra.
            foreach ($blocks as $b) {
                if (($b['in'] === null || $b['out'] === null) && abs($punch - ($b['start'] + $b['end']) / 2) <= ($b['end'] - $b['start']) / 2 + $this->rules['match_window']) {
                    $review[] = $punch;
                    break;
                }
            }
        }
        sort($review);

        return $review;
    }
}
