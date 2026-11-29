<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model;
class LifeGroup extends Model { public function organisationUnit(){ return $this->belongsTo(OrganisationUnit::class); } protected $fillable=['organisation_unit_id','name','description','leader_user_id','member_limit','meeting_day','meeting_time','meeting_location','is_active']; protected $casts=['is_active'=>'boolean']; public function members(){return $this->hasMany(LifeGroupMember::class);}
    public function leader(){ return $this->belongsTo(User::class,'leader_user_id'); }
    public function meetings(){ return $this->hasMany(LifeGroupMeeting::class)->latest('held_on'); }
    /** The named leader, or an active member with the leader role, may record meetings. */
    public function isLedBy(User $user): bool { return (int) $this->leader_user_id === (int) $user->id || $this->members()->where('user_id',$user->id)->where('role','leader')->where('status','active')->exists(); }
    /** Safeguarding: a group with teens must have a named leader who is not a teen themselves. */
    public function hasAdultLeader(): bool { $leader = $this->leader; return $leader !== null && $leader->youthProfile?->age_category !== 'teen'; }
}
