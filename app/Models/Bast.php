<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Bast extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'signed_date' => 'date', 'scope_items' => 'array'];

    public function project() { return $this->belongsTo(Project::class); }
    public function salesOrder() { return $this->belongsTo(SalesOrder::class); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
}
