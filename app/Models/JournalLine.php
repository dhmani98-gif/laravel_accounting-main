<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class JournalLine extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $line): void {
            $entry = $line->journalEntry;

            if ($entry?->isLocked() && $line->exists) {
                throw new LogicException(__('accounting.journal_locked'));
            }
        });

        static::deleting(function (self $line): void {
            if ($line->journalEntry?->isLocked()) {
                throw new LogicException(__('accounting.journal_locked'));
            }
        });
    }

    public $timestamps = false;

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'description',
        'debit',
        'credit',
        'cost_center',
    ];

    protected $casts = [
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
    ];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
