<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Reminder;
use Illuminate\Support\Facades\DB;
use App\Models\UserChallenge;

class CalendarController extends Controller
{
    /**
     * Get calendar events with optional date or month/year filters
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $query = CalendarEvent::where('user_id', Auth::id());

            if ($request->has('date')) {
                $query->onDate($request->date);
            }

            if ($request->has('month') && $request->has('year')) {
                $query->month($request->year, $request->month);
            }

            $events = $query->orderBy('date')->orderBy('time')->get();

            return response()->json([
                'success' => true,
                'data' => $events
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب أحداث التقويم',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Create a new calendar event
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'date' => 'required|date',
                'time' => 'required|date_format:H:i',
                'color' => 'nullable|string'
            ]);

            $event = CalendarEvent::create([
                'user_id' => Auth::id(),
                'title' => $request->title,
                'description' => $request->description,
                'date' => $request->date,
                'time' => $request->time,
                'color' => $request->color ?? '#92B775',
                'is_completed' => false
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إنشاء الحدث بنجاح',
                'data' => $event
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إنشاء الحدث',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Update event and create notification for changes
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, int $id)
    {
        try {
            $event = CalendarEvent::where('user_id', Auth::id())->findOrFail($id);

            $validated = $request->validate([
                'title' => 'sometimes|string|max:255',
                'description' => 'nullable|string',
                'date' => 'sometimes|date',
                'time' => 'sometimes|date_format:H:i',
                'color' => 'nullable|string',
                'is_completed' => 'sometimes|boolean'
            ]);

            $oldTitle = $event->title;
            $oldDate = $event->date;
            $oldTime = $event->time;

            // البيانات المتحقق منها فقط؛ لا يمكن تغيير user_id أو task_id
            $event->update($validated);

            $changes = [];
            if ($request->has('title') && $request->title !== $oldTitle) {
                $changes[] = "العنوان من '{$oldTitle}' إلى '{$request->title}'";
            }
            if ($request->has('date') && $request->date !== $oldDate) {
                $changes[] = "التاريخ من '{$oldDate}' إلى '{$request->date}'";
            }
            if ($request->has('time') && $request->time !== $oldTime) {
                $changes[] = "الوقت من '{$oldTime}' إلى '{$request->time}'";
            }

            if (!empty($changes)) {
                $changeText = implode("، ", $changes);
                $newTitle = $request->title ?? $oldTitle;
                
                Notification::create([
                    'user_id' => Auth::id(),
                    'type' => 'system',
                    'message' => "تم تحديث حدث: {$newTitle}",
                    'data' => [
                        'title' => "تم تحديث: {$newTitle}",
                        'message' => "التغييرات: {$changeText}",
                        'event_id' => $event->id,
                        'changes' => $changes,
                        'old_title' => $oldTitle,
                        'new_title' => $request->title ?? $oldTitle
                    ],
                    'is_read' => false,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'تم تحديث الحدث بنجاح' . (!empty($changes) ? ' ' : ''),
                'data' => $event
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث الحدث',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Delete event with notification and cleanup of reminders
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(int $id)
    {
        try {
            $event = CalendarEvent::where('user_id', Auth::id())->findOrFail($id);
            
            $eventTitle = $event->title;
            $eventDate = $event->date;
            $eventTime = $event->time;
            
            Reminder::where('calendar_event_id', $id)->delete();
            $event->delete();

            Notification::create([
                'user_id' => Auth::id(),
                'type' => 'system',
                'message' => "تم حذف حدث: {$eventTitle}",
                'data' => [
                    'title' => "تم حذف: {$eventTitle}",
                    'message' => "تم حذف الحدث '{$eventTitle}' نهائياً",
                    'event_id' => $id,
                    'deleted_event' => [
                        'title' => $eventTitle,
                        'date' => $eventDate,
                        'time' => $eventTime
                    ]
                ],
                'is_read' => false,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم حذف الحدث بنجاح ',
                'data' => [
                    'deleted_event' => [
                        'title' => $eventTitle,
                        'date' => $eventDate,
                        'time' => $eventTime
                    ]
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في حذف الحدث',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * et today's events for dashboard display
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTodayEvents(Request $request)
    {
        try {
            $events = CalendarEvent::where('user_id', Auth::id())
                ->whereDate('date', today())
                ->orderBy('time')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $events
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب أحداث اليوم',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get all events for a specific month (for calendar view)
     * 
     * @param int $year
     * @param int $month
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMonthEvents(int $year, int $month)
    {
        try {
            $startDate = "{$year}-{$month}-01";
            $endDate = date("Y-m-t", strtotime($startDate));

            $events = CalendarEvent::where('user_id', Auth::id())
                ->whereBetween('date', [$startDate, $endDate])
                ->orderBy('date', 'asc')
                ->orderBy('time', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $events,
                'meta' => [
                    'year' => $year,
                    'month' => $month,
                    'total' => $events->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب أحداث الشهر',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Toggle event completion status (no notification - handled by frontend)
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function markAsCompleted(int $id)
    {
        try {
            $event = CalendarEvent::where('user_id', Auth::id())->findOrFail($id);
            $event->is_completed = !$event->is_completed;
            $event->save();

            return response()->json([
                'success' => true,
                'message' => $event->is_completed ? 'تم إكمال الحدث 🎉' : 'تم إلغاء إكمال الحدث',
                'data' => $event
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث حالة الحدث',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Set reminder for event and create notification
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function setReminder(Request $request, int $id)
    {
        try {
            $event = CalendarEvent::where('user_id', Auth::id())->findOrFail($id);
            $user = Auth::user();
            
            $request->validate([
                'reminder_time' => 'required|date'
            ]);
            
            Reminder::where('calendar_event_id', $event->id)->delete();
            
            $reminder = Reminder::create([
                'user_id' => $user->id,
                'calendar_event_id' => $event->id,
                'reminder_time' => $request->reminder_time,
                'is_sent' => false
            ]);
            
            $notification = Notification::create([
                'user_id' => $user->id,
                'type' => 'reminder',
                'message' => "تذكير: {$event->title}",
                'data' => [
                    'title' => "تذكير: {$event->title}",
                    'message' => "موعد التذكير: " . date('h:i A', strtotime($request->reminder_time)),
                    'event_id' => $event->id,
                    'reminder_time' => $request->reminder_time
                ],
                'is_read' => false,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم ضبط التذكير وإرسال الإشعار بنجاح ',
                'data' => [
                    'reminder' => $reminder,
                    'notification' => $notification
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'بيانات غير صالحة',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في ضبط التذكير',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }



    
}