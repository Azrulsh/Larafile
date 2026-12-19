<?php
namespace App;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\FilterByUser;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Class File
 *
 * @package App
 * @property string $uuid
 * @property string $folder
 * @property string $created_by
*/
class File extends Model implements HasMedia
{
    use HasFactory, SoftDeletes, FilterByUser, InteractsWithMedia;

    public const BASIC_LIMIT = 5;
    public const MAX_UPLOAD_BATCH = 10;

    public function listingMedia(): MorphMany
    {
        return $this->media()
            ->select(['id', 'model_id', 'name', 'file_name', 'size'])
            ->where('collection_name', 'filename')
            ->orderBy('order_column')
            ->orderBy('id');
    }

    public static function checkCapacity(int $ownerId, int $incoming): void
    {
        // Store and restore lock the same account before counting active files.
        $owner = User::lockForUpdate()->findOrFail($ownerId);
        if ($owner->hasFileLimit() && self::withoutGlobalScope('created_by_id')
            ->where('created_by_id', $ownerId)->count() + $incoming > self::BASIC_LIMIT) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'filename_id' => 'Your account allows up to '.self::BASIC_LIMIT.' active files.',
            ]);
        }
    }

    protected $fillable = ['uuid', 'folder_id', 'created_by_id'];
    
    

    /**
     * Set to null if empty
     * @param $input
     */
    public function setFolderIdAttribute($input)
    {
        $this->attributes['folder_id'] = $input ? $input : null;
    }

    /**
     * Set to null if empty
     * @param $input
     */
    public function setCreatedByIdAttribute($input)
    {
        $this->attributes['created_by_id'] = $input ? $input : null;
    }
    
    public function folder()
    {
        return $this->belongsTo(Folder::class, 'folder_id')->withTrashed();
    }
    
    public function created_by()
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
    
}
