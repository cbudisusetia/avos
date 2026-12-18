<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class TaxWithholding extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['certificate_date' => 'date'];

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
}
