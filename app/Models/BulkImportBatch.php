<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One uploaded bulk-import file and where it stands: checked (preview), confirmed, imported or failed. The file itself
 * and the downloadable problem report live on the local disk; this row holds the outcome the pages show.
 */
class BulkImportBatch extends Model
{
    public const IN_FLIGHT = ['queued', 'checking', 'confirmed', 'importing'];

    protected $fillable = [
        'module', 'store_id', 'user_id', 'actor', 'original_name', 'format', 'file_path', 'zip_path', 'zip_name', 'mode', 'stop_on_error', 'status',
        'progress_done', 'progress_total', 'summary', 'rows', 'warnings', 'report_path', 'error', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'stop_on_error' => 'boolean',
        'progress_done' => 'integer',
        'progress_total' => 'integer',
        'summary' => 'array',
        'rows' => 'array',
        'warnings' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function inFlight(): bool
    {
        return in_array($this->status, self::IN_FLIGHT, true);
    }

    /** @return array<string, mixed> what the pages and the API show */
    public function present(bool $withRows = true): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'mode' => $this->mode,
            'stop_on_error' => $this->stop_on_error,
            'file' => $this->original_name,
            'pictures_file' => $this->zip_name,
            'in_flight' => $this->inFlight(),
            'progress' => ['done' => $this->progress_done, 'total' => $this->progress_total],
            'summary' => $this->summary,
            'rows' => $withRows ? ($this->rows ?? []) : null,
            'warnings' => $this->warnings ?? [],
            'has_report' => (bool) $this->report_path,
            'applied' => $this->status === 'completed',
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
