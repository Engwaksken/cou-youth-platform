<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller; use App\Models\NotificationPreference; use Illuminate\Http\Request;
class NotificationPreferenceController extends Controller {
 public function show(Request $r){return response()->json(NotificationPreference::forUser($r->user()->id));}
 public function update(Request $r){$data=$r->validate(['in_app'=>'sometimes|boolean','push'=>'sometimes|boolean','email'=>'sometimes|boolean','events'=>'sometimes|boolean','discipleship'=>'sometimes|boolean','opportunities'=>'sometimes|boolean','donations'=>'sometimes|boolean','life_groups'=>'sometimes|boolean','missions'=>'sometimes|boolean','general'=>'sometimes|boolean','birthdays'=>'sometimes|boolean','quiet_hours'=>'sometimes|boolean','quiet_start'=>'sometimes|date_format:H:i','quiet_end'=>'sometimes|date_format:H:i','email_frequency'=>'sometimes|in:instant,daily,weekly']);$p=NotificationPreference::forUser($r->user()->id);$p->update($data);return response()->json(['message'=>'Notification preferences updated.','preferences'=>$p->fresh()]);}
}
