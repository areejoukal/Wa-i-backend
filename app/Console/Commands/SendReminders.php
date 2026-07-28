<?php

namespace App\Console\Commands;

use App\Models\Reminder;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SendReminders extends Command
{
    protected $signature = 'reminders:send';
    protected $description = 'إرسال تذكيرات الأحداث';

    public function handle()
    {
        $this->info('🔍 جاري البحث عن التذكيرات...');
        $this->info('📅 الوقت الحالي: ' . Carbon::now()->format('Y-m-d H:i:s'));
        
        try {
            // ✅ جلب التذكيرات التي لم ترسل بعد ووقتها حان
            $reminders = Reminder::where('is_sent', false)
                ->where('reminder_time', '<=', Carbon::now())
                ->get();

            $this->info("📊 عدد التذكيرات الجاهزة: " . $reminders->count());

            if ($reminders->isEmpty()) {
                $this->info('📭 لا توجد تذكيرات لإرسالها');
                return Command::SUCCESS;
            }

            $sentCount = 0;

            foreach ($reminders as $reminder) {
                $this->info("📨 جاري إرسال تذكير ID: {$reminder->id}");
                $this->info("⏰ وقت التذكير: {$reminder->reminder_time}");
                
                $user = User::find($reminder->user_id);
                
                if (!$user) {
                    $this->warn("⚠️ المستخدم غير موجود للتذكير ID: {$reminder->id}");
                    continue;
                }
                
                try {
                    // ✅ الحصول على عنوان المهمة
                    $taskTitle = 'تذكير';
                    
                    if ($reminder->task_id) {
                        $task = DB::table('tasks')->where('id', $reminder->task_id)->first();
                        if ($task) {
                            $taskTitle = $task->title;
                            $this->info("📌 المهمة: {$taskTitle}");
                        } else {
                            $this->warn("⚠️ المهمة ID {$reminder->task_id} غير موجودة");
                        }
                    }
                    
                    if ($taskTitle === 'تذكير' && $reminder->calendar_event_id) {
                        $event = DB::table('calendar_events')->where('id', $reminder->calendar_event_id)->first();
                        if ($event) {
                            $taskTitle = $event->title;
                            $this->info("📌 الحدث: {$taskTitle}");
                        }
                    }
                    
                    // ✅ إنشاء إشعار
                    $notificationId = DB::table('notifications')->insertGetId([
                        'user_id' => $user->id,
                        'type' => 'reminder',
                        'message' => "🔔 حان وقت التذكير: {$taskTitle}",
                        'link' => '/dashboard',
                        'is_read' => false,
                        'read_at' => null,
                        'data' => json_encode([
                            'icon' => '⏰',
                            'task_id' => $reminder->task_id,
                            'task_title' => $taskTitle,
                            'reminder_id' => $reminder->id,
                            'reminder_time' => $reminder->reminder_time->toDateTimeString()
                        ]),
                        'created_at' => Carbon::now(),
                        'updated_at' => Carbon::now()
                    ]);
                    
                    $this->info("📝 تم إنشاء إشعار ID: {$notificationId}");
                    
                    // ✅ تحديث حالة التذكير
                    $reminder->update([
                        'is_sent' => true,
                        'sent_at' => Carbon::now()
                    ]);
                    
                    $sentCount++;
                    $this->info("✅ تم إرسال تذكير: {$taskTitle}");
                    
                } catch (\Exception $e) {
                    $this->error("❌ خطأ في إرسال التذكير ID {$reminder->id}: {$e->getMessage()}");
                    $this->error("📍 في السطر: {$e->getLine()}");
                }
            }

            $this->info("📨 تم إرسال {$sentCount} تذكيرات");
            
        } catch (\Exception $e) {
            $this->error("❌ خطأ عام: {$e->getMessage()}");
            $this->error("📍 في السطر: {$e->getLine()}");
        }
        
        return Command::SUCCESS;
    }
}