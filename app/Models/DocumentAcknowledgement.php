<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentAcknowledgement extends Model
{
    protected $table = 'document_acknowledgements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'explained_at' => 'date',
        ];
    }

    public function documentVersion() { return $this->belongsTo(DocumentVersion::class); }
    public function attachment() { return $this->belongsTo(Attachment::class); }
}
