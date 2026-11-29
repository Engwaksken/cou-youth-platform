<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedbackSubmission extends Model
{
    public const CATEGORIES = ['suggestion' => 'Suggestion', 'problem' => 'Something is not working', 'praise' => 'Something I liked', 'other' => 'Other'];

    public const STATUSES = ['new' => 'New', 'reviewed' => 'Reviewed', 'closed' => 'Closed'];

    protected $fillable = ['user_id', 'organisation_unit_id', 'category', 'message', 'page_url', 'requires_safeguarding_review', 'status', 'admin_notes', 'reviewed_by'];

    protected $casts = ['requires_safeguarding_review' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }
}
