<?php

namespace App\Models\Admin;

use App\Base\Uuid\UuidModel;
use App\Models\Traits\HasActive;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class FranchiseOwnerDocument extends Model
{
    use HasActive, UuidModel,SoftDeletes;

    protected $table = 'franchise_owner_documents';

    protected $fillable = [
        'owner_id', 'document_id', 'image','identify_number','expiry_date','document_status','comment',
        'back_image'
    ];

    public function franchiseOwner()
    {
        return $this->belongsTo(Franchise::class, 'owner_id', 'id');
    }

    public function franchiseOwnerNeededDocuments()
    {
        return $this->belongsTo(FranchiseOwnerNeededDocument::class, 'document_id', 'id');
    }

    public function getImageAttribute($value)
    {
        if (empty($value)) {
            return null;
        }
        // return Storage::disk(env('FILESYSTEM_DRIVER'))->url(file_path($this->uploadPath(), $value));
        $relativePath = file_path($this->uploadPath(), $value);
        return url('storage/' . $relativePath);
    }
    /**
     * Accessor: Get the full file path for the back image.
     */
    public function getBackImageAttribute($value)
    {
        if (empty($value)) {
            return null;
        }
        // return Storage::disk(env('FILESYSTEM_DRIVER'))->url(file_path($this->uploadPath(), $value));
        $relativePath = file_path($this->uploadPath(), $value);
        return url('storage/' . $relativePath);
    }
    public function uploadPath()
    {
        if (!$this->franchiseOwner()->exists()) {
            return null;
        }
        return folder_merge(config('base.franchise-owner.upload.documents.path'), $this->franchiseOwner->id);
    }

    public function getExpiryDateAttribute($value)
    {
        if ($value==null) {
            return null;
        }
        $timezone = auth()->user()->timezone?:config('app.timezone');
        return Carbon::parse($value)->setTimezone($timezone)->format('Y-m-d');
    }
}
