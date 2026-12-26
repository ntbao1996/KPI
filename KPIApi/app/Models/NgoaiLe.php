<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Miễn tính đi trễ lâu dài của một người. */
class NgoaiLe extends Model
{
    protected $table = 'exemptions';

    protected $fillable = ['employee_id', 'session', 'starts_on', 'ends_on', 'reason'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'employee_id');
    }

    /** @return list<string> các buổi được miễn */
    public function sessions(): array
    {
        return $this->session === 'all' ? ['am', 'pm'] : [$this->session];
    }

    public function covers(string $date): bool
    {
        return $this->starts_on <= $date && ($this->ends_on === null || $this->ends_on >= $date);
    }
}
