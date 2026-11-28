<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class JournalEntry extends Model
{
    use BelongsToCompany;

    protected static function booted(): void
    {
        static::saving(function (self $entry): void {
            if (!$entry->exists || !in_array($entry->getOriginal('status'), ['posted', 'reversed'], true)) {
                return;
            }

            $dirty = array_keys($entry->getDirty());
            $allowed = ['status', 'reversed_by', 'reversed_at', 'updated_at'];

            if (
                $entry->getOriginal('status') !== 'posted'
                || array_diff($dirty, $allowed) !== []
                || $entry->getAttribute('status') !== 'reversed'
            ) {
                throw new LogicException(__('accounting.journal_locked'));
            }
        });

        static::deleting(function (self $entry): void {
            if ($entry->isLocked()) {
                throw new LogicException(__('accounting.journal_locked'));
            }
        });
    }

    protected $fillable = [
        'entry_number',
        'entry_date',
        'description',
        'reference',
        'source_type',
        'source_id',
        'entry_type',
        'entry_origin',
        'status',
        'total_debit',
        'total_credit',
        'company_id',
        'created_by',
        'posted_by',
        'posted_at',
        'reversal_of_id',
        'locked_at',
        'reversed_by',
        'reversed_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'posted_at' => 'datetime',
        'locked_at' => 'datetime',
        'reversed_at' => 'datetime',
        'source_id' => 'integer',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversal(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of_id');
    }

    public function isLocked(): bool
    {
        return $this->status === 'posted' || $this->locked_at !== null;
    }
}
