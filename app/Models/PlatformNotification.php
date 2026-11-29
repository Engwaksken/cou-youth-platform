<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PlatformNotification extends Model {
 /** Topics members can switch off in their notification preferences (column name => label). */
 public const TOPICS=['events'=>'Events','life_groups'=>'Life groups','discipleship'=>'Learning & leadership','opportunities'=>'Opportunities','donations'=>'Giving','missions'=>'Missions'];
 protected $fillable=['title','body','channel','organisation_unit_id','age_category','action_url','scheduled_at','sent_at','created_by','is_active','topic','audience'];
 protected $casts=['scheduled_at'=>'datetime','sent_at'=>'datetime','is_active'=>'boolean'];
 public function organisationUnit(){ return $this->belongsTo(OrganisationUnit::class); }
 public function receipts(){ return $this->hasMany(PlatformNotificationReceipt::class); }
}
