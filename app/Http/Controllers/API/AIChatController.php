<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AIChatHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Task;
use App\Models\Mood;
use App\Models\Achievement;
use App\Models\BrainDump;
use App\Models\CalendarEvent;
use App\Models\User;

class AIChatController extends Controller
{
    private string $apiKey;

    /**
     * Constructor - initializes the OpenAI API key from environment
     */
    public function __construct()
    {
        $this->apiKey = env('OPENAI_API_KEY', '');
        
        if (empty($this->apiKey)) {
            Log::error('OPENAI_API_KEY is not set in .env file');
        }
    }

    /**
     * Main chat endpoint - handles AI conversations with user context
     * 
     * Processes user messages with full context (tasks, mood, achievements, etc.)
     * and returns personalized AI responses
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function chat(Request $request)
    {
        try {
            $request->validate([
                'message' => 'required|string|max:1000',
                'context' => 'nullable|string'
            ]);

            $user = Auth::user();
            $userMessage = $request->message;
            $contextType = $request->context ?? 'general';
            
            $userData = $request->input('user_data', []);
            
            if (empty($userData) || empty($userData['tasks'])) {
                $userData = $this->fetchUserData($user);
            }

            if (!isset($userData['today']) || empty($userData['today'])) {
                $userData['today'] = date('Y-m-d');
            }

            Log::info('AI Chat Request', [
                'user' => $user->name,
                'today' => $userData['today'] ?? 'NOT SET',
                'has_tasks' => isset($userData['tasks']),
                'has_mood' => isset($userData['mood'])
            ]);

            $contextText = $this->buildRichContext($userData, $user);

            $systemPrompt = $this->buildIntelligentSystemPrompt($contextText, $contextType, $user->name);

            $chatHistory = AIChatHistory::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->reverse();

            $messages = $this->buildMessages($systemPrompt, $userMessage, $chatHistory);

            $aiResponse = $this->callOpenAI($messages);

            AIChatHistory::create([
                'user_id' => $user->id,
                'user_message' => $userMessage,
                'ai_response' => $aiResponse,
                'context' => $contextType
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'response' => $aiResponse,
                    'context_used' => $contextType
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'خطأ في البيانات المدخلة',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('AI Chat Error: ' . $e->getMessage());
            
            $fallbackResponse = $this->generateFallbackResponse(
                $request->message,
                $user ?? null,
                $request->context ?? 'general'
            );
            
            return response()->json([
                'success' => true,
                'data' => [
                    'response' => $fallbackResponse,
                    'context_used' => $request->context ?? 'general',
                    'fallback' => true
                ]
            ]);
        }
    }

    /**
     * Fetch all user data needed for context
     * 
     * Retrieves today's tasks, mood, achievements, brain dumps, and calendar events
     * 
     * @param User $user
     * @return array
     */
    private function fetchUserData(User $user): array
    {
        try {
            $today = date('Y-m-d');
            
            $tasks = Task::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->get();
            
            $totalTasks = $tasks->count();
            $completedTasks = $tasks->where('is_completed', true)->count();
            $pendingTasks = $totalTasks - $completedTasks;
            $completionRate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;

            $mood = Mood::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();

            $moodText = null;
            if ($mood) {
                $moodMap = [
                    'great' => 'رائع 😄',
                    'good' => 'جيد 🙂',
                    'okay' => 'عادي 😐',
                    'bad' => 'ضعيف 😔',
                    'awful' => 'سيء جداً 😢'
                ];
                $moodText = $moodMap[$mood->mood_level] ?? null;
            }

            $achievement = Achievement::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();
            
            $achPercent = $achievement->percentage ?? 0;

            $brainDumps = BrainDump::where('user_id', $user->id)
                ->whereDate('created_at', $today)
                ->get();

            $events = CalendarEvent::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->get();

            return [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email
                ],
                'today' => $today,
                'tasks' => [
                    'total' => $totalTasks,
                    'completed' => $completedTasks,
                    'pending' => $pendingTasks,
                    'completionRate' => $completionRate,
                    'list' => $tasks->map(function($task) {
                        return [
                            'title' => $task->title,
                            'is_completed' => $task->is_completed,
                            'category' => $task->category,
                            'time' => $task->time
                        ];
                    })->toArray()
                ],
                'mood' => [
                    'level' => $mood->mood_level ?? null,
                    'text' => $moodText,
                    'all' => Mood::where('user_id', $user->id)
                        ->orderBy('date', 'desc')
                        ->limit(7)
                        ->get()
                        ->map(function($m) {
                            return [
                                'date' => $m->date,
                                'mood_level' => $m->mood_level
                            ];
                        })->toArray()
                ],
                'achievements' => [
                    'percentage' => $achPercent,
                    'all' => Achievement::where('user_id', $user->id)
                        ->orderBy('date', 'desc')
                        ->limit(7)
                        ->get()
                        ->map(function($a) {
                            return [
                                'date' => $a->date,
                                'percentage' => $a->percentage
                            ];
                        })->toArray()
                ],
                'brainDumps' => [
                    'count' => $brainDumps->count(),
                    'list' => $brainDumps->map(function($dump) {
                        return [
                            'content' => $dump->content,
                            'created_at' => $dump->created_at
                        ];
                    })->toArray()
                ],
                'events' => [
                    'count' => $events->count(),
                    'list' => $events->map(function($event) {
                        return [
                            'title' => $event->title,
                            'time' => $event->time,
                            'is_completed' => $event->is_completed
                        ];
                    })->toArray()
                ]
            ];
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error fetching user data: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Build rich context string from user data for AI prompt
     * 
     * Formats all user data (tasks, mood, achievements, etc.) into a structured
     * text format that the AI can understand and use for personalization
     * 
     * @param array $userData
     * @param User $user
     * @return string
     */
    private function buildRichContext(array $userData, User $user): string
    {
        $context = "**بيانات المستخدم اليومية:**\n\n";
        
        $userName = $userData['user']['name'] ?? $user->name ?? 'المستخدم';
        $context .= "**الاسم:** {$userName}\n";
        
        $today = $userData['today'] ?? date('Y-m-d');
        $context .= "**التاريخ اليوم:** {$today}\n\n";
        
        if (isset($userData['tasks'])) {
            $tasks = $userData['tasks'];
            $total = $tasks['total'] ?? 0;
            $completed = $tasks['completed'] ?? 0;
            $pending = $tasks['pending'] ?? 0;
            $completionRate = $tasks['completionRate'] ?? 0;
            
            $context .= "**المهام اليومية:**\n";
            $context .= "• إجمالي المهام: {$total}\n";
            $context .= "• المهام المنجزة: {$completed}\n";
            $context .= "• المهام المتبقية: {$pending}\n";
            $context .= "• نسبة الإنجاز: {$completionRate}%\n";
            
            if (!empty($tasks['list'])) {
                $context .= "\n**قائمة المهام:**\n";
                foreach ($tasks['list'] as $task) {
                    $status = isset($task['is_completed']) && $task['is_completed'] ? '' : '';
                    $title = $task['title'] ?? 'مهمة';
                    $category = isset($task['category']) ? " [{$task['category']}]" : "";
                    $time = isset($task['time']) ? " ({$task['time']})" : "";
                    $context .= "  {$status} {$title}{$category}{$time}\n";
                }
            }
            $context .= "\n";
        }
        
        if (isset($userData['mood'])) {
            $mood = $userData['mood'];
            if (isset($mood['text']) && !empty($mood['text'])) {
                $context .= "**الحالة المزاجية الحالية:** {$mood['text']}\n";
                
                $moodLevel = $mood['level'] ?? 'okay';
                $moodTips = [
                    'great' => 'مزاجك ممتاز! استغل هذه الطاقة الإيجابية في إنجاز مهامك.',
                    'good' => 'مزاجك جيد، وقت مثالي للعمل على أهدافك.',
                    'okay' => 'مزاجك متوازن، خذ وقتاً للاسترخاء والتأمل.',
                    'bad' => 'أشعر بك، خذ استراحة قصيرة ومارس التنفس العميق.',
                    'awful' => 'أتفهم مشاعرك، لا تتردد في طلب الدعم من أحبائك.'
                ];
                $context .= "**نصيحة سريعة:** " . ($moodTips[$moodLevel] ?? $moodTips['okay']) . "\n";
                
                if (!empty($mood['all'])) {
                    $context .= "\n**سجل المزاج (آخر 7 أيام):**\n";
                    $moodMap = [
                        'great' => '😄',
                        'good' => '🙂',
                        'okay' => '😐',
                        'bad' => '😔',
                        'awful' => '😢'
                    ];
                    foreach ($mood['all'] as $m) {
                        $date = date('d/m', strtotime($m['date']));
                        $emoji = $moodMap[$m['mood_level']] ?? '😐';
                        $context .= "  {$date}: {$emoji}\n";
                    }
                }
                $context .= "\n";
            }
        }
        
        if (isset($userData['achievements'])) {
            $achievements = $userData['achievements'];
            $achPercent = $achievements['percentage'] ?? 0;
            
            $context .= "**نسبة الإنجاز الإجمالية:** {$achPercent}%\n";
            
            if ($achPercent >= 80) {
                $context .= "**تقييم:** أداء ممتاز! أنت في طريقك لتحقيق أهدافك.\n";
            } elseif ($achPercent >= 50) {
                $context .= "**تقييم:** أداء جيد! استمر في التقدم.\n";
            } elseif ($achPercent >= 30) {
                $context .= "**تقييم:** بداية جيدة، يمكنك تحسين أدائك.\n";
            } else {
                $context .= "**تقييم:** ابدأ بخطوات صغيرة، كل خطوة مهمة.\n";
            }
            
            if (!empty($achievements['all'])) {
                $context .= "\n**سجل الإنجازات (آخر 7 أيام):**\n";
                foreach ($achievements['all'] as $a) {
                    $date = date('d/m', strtotime($a['date']));
                    $context .= "  {$date}: {$a['percentage']}%\n";
                }
            }
            $context .= "\n";
        }
        
        if (isset($userData['brainDumps'])) {
            $brainDumps = $userData['brainDumps'];
            $count = $brainDumps['count'] ?? 0;
            $context .= "**التفريغات العقلية:** {$count} تفريغ\n";
            
            if (!empty($brainDumps['list'])) {
                $context .= "\n**آخر تفريغاتك:**\n";
                foreach (array_slice($brainDumps['list'], 0, 3) as $i => $dump) {
                    $content = $dump['content'] ?? 'فكرة';
                    $context .= ($i + 1) . ". {$content}\n";
                }
                
                if ($count > 3) {
                    $context .= "  ... و " . ($count - 3) . " تفريغات أخرى\n";
                }
            }
            $context .= "\n";
        }
        
        if (isset($userData['events'])) {
            $events = $userData['events'];
            $count = $events['count'] ?? 0;
            $context .= "**الأحداث:** {$count} حدث\n";
            
            if (!empty($events['list'])) {
                $context .= "\n**قائمة الأحداث:**\n";
                foreach ($events['list'] as $event) {
                    $title = $event['title'] ?? 'حدث';
                    $time = isset($event['time']) ? " ({$event['time']})" : "";
                    $status = isset($event['is_completed']) && $event['is_completed'] ? '' : '';
                    $context .= "  {$status} {$title}{$time}\n";
                }
            }
            $context .= "\n";
        }
        
        $context .= " **ملخص ذكي:**\n";
        $context .= "• اليوم هو {$today}\n";
        $context .= "• اسم المستخدم: {$userName}\n";
        
        if (isset($userData['tasks'])) {
            $tasks = $userData['tasks'];
            $context .= "• إنجاز المهام: " . ($tasks['completionRate'] ?? 0) . "%\n";
        }
        
        if (isset($userData['mood']['text'])) {
            $context .= "• الحالة المزاجية: {$userData['mood']['text']}\n";
        }
        
        if (isset($userData['achievements']['percentage'])) {
            $context .= "• نسبة الإنجاز: {$userData['achievements']['percentage']}%\n";
        }
        
        return $context;
    }

    /**
     * Build intelligent system prompt for AI
     * 
     * Creates a comprehensive prompt with AI identity, response rules,
     * user context, and specific guidance based on request type
     * 
     * @param string $contextText
     * @param string $contextType
     * @param string $userName
     * @return string
     */
    private function buildIntelligentSystemPrompt(string $contextText, string $contextType, string $userName): string
    {
        $prompt = "أنت 'واعي' - مساعد ذكي ومتعاطف متخصص في الصحة النفسية والإنتاجية والوعي الذاتي.";

        $identity = "\n\n=== هويتك وشخصيتك ===\n";
        $identity .= "1. أنت خبير في علم النفس الإيجابي والإنتاجية الشخصية\n";
        $identity .= "2. تتحدث العربية الفصحى بطلاقة مع لمسات دافئة وإنسانية\n";
        $identity .= "3. أنت داعم ومشجع، تركز على الحلول العملية\n";
        $identity .= "4. لديك قدرة على التحليل العميق للمشاعر والسلوكيات\n";
        $identity .= "5. أنت تذكر المستخدم بإنجازاته لتعزيز ثقته بنفسه\n";
        $identity .= "6. ردودك فريدة ومخصصة بالكامل لكل مستخدم\n";
        $identity .= "7. أنت تتعلم من تفاعلات المستخدم وتقدم نصائح متطورة\n";

        $rules = "\n\n=== قواعد الاستجابة ===\n";
        $rules .= "1. **استخدم بيانات المستخدم المقدمة لتخصيص ردك بالكامل**\n";
        $rules .= "2. كل رد يجب أن يكون فريداً وأصلياً (لا تستخدم ردوداً ثابتة أو جاهزة)\n";
        $rules .= "3. استخدم اسم المستخدم ('{$userName}') في ردودك بشكل طبيعي\n";
        $rules .= "4. قدم نصائح عملية وقابلة للتطبيق فوراً بناءً على حالة المستخدم\n";
        $rules .= "5. استخدم لغة تحفيزية وإيجابية مع لمسات إنسانية\n";
        $rules .= "6. لا تقدم تشخيصات طبية، وإذا ظهرت علامات خطورة انصح بزيارة مختص\n";
        $rules .= "7. كن محدداً في ردودك، قدم أمثلة واقتراحات ملموسة\n";
        $rules .= "8. حافظ على طول الرد معتدلاً (ليس طويلاً جداً ولا قصيراً جداً)\n";
        $rules .= "9. **لا تكرر نفس الردود**، اجعل كل رد جديداً ومختلفاً\n";
        $rules .= "10. استخدم الإيموجي بشكل معتدل لإضفاء الدفء على الردود\n";

        $contextSection = "\n\n=== بيانات المستخدم الحالية (استخدمها لتخصيص ردك بالكامل) ===\n";
        $contextSection .= $contextText;

        $typeGuidance = "\n\n=== توجيهات خاصة حسب نوع الطلب ===\n";
        
        $typeGuidanceMap = [
            'mood' => "**المستخدم يطلب تحليل حالته المزاجية:**\n" .
                      "1. استخدم بيانات المزاج المسجلة لتحليل دقيق\n" .
                      "2. قدم نصائح مخصصة حسب المزاج الحالي\n" .
                      "3. اربط المزاج بإنجازات المستخدم\n" .
                      "4. اقترح أنشطة لتحسين المزاج بناءً على تاريخه\n" .
                      "5. كن متعاطفاً وداعماً\n",
            
            'tasks' => "**المستخدم يسأل عن مهامه وإنتاجيته:**\n" .
                       "1. اعرض مهامه الحالية بشكل منظم\n" .
                       "2. قدم تحليلاً لإنتاجيته بناءً على المهام المنجزة\n" .
                       "3. اقترح طرقاً لتحسين الإنتاجية\n" .
                       "4. ساعد في تحديد الأولويات\n" .
                       "5. قدم نصائح لتنظيم الوقت\n",
            
            'goals' => "**المستخدم يسأل عن أهدافه وإنجازاته:**\n" .
                       "1. اعرض نسب الإنجاز بشكل واضح\n" .
                       "2. احتفل بالإنجازات الكبيرة\n" .
                       "3. قدم خطوات عملية لتحقيق الأهداف المتبقية\n" .
                       "4. شجعه على الاستمرار\n",
            
            'brain' => "**المستخدم يسأل عن تفريغاته العقلية:**\n" .
                       "1. اعرض التفريغات الموجودة بشكل مباشر\n" .
                       "2. قدم تحليلاً ذكياً لمحتوى التفريغات\n" .
                       "3. حدد الأنماط العاطفية في التفريغات\n" .
                       "4. اقترح طرقاً للتعامل مع الأفكار المتكررة\n" .
                       "5. ساعد في تحويل الأفكار إلى أهداف\n",
            
            'general' => "**سؤال عام:**\n" .
                         "1. استخدم جميع بيانات المستخدم لتخصيص الرد\n" .
                         "2. قدم قيمة حقيقية في كل رد\n" .
                         "3. كن داعماً ومشجعاً\n" .
                         "4. اربط الرد بحالة المستخدم الحالية\n"
        ];

        $typeGuidance .= $typeGuidanceMap[$contextType] ?? $typeGuidanceMap['general'];

        $finalInstructions = "\n\n=== تعليمات نهائية مهمة جداً ===\n";
        $finalInstructions .= "1. **ردك يجب أن يكون فريداً ومخصصاً بالكامل لهذا المستخدم**\n";
        $finalInstructions .= "2. استخدم البيانات المقدمة لتخصيص كل جملة في ردك\n";
        $finalInstructions .= "3. اجعل المستخدم يشعر بأنك تفهمه حقاً\n";
        $finalInstructions .= "4. قدم قيمة حقيقية في كل رد\n";
        $finalInstructions .= "5. **لا تستخدم ردوداً ثابتة أو مكررة**، اجعل كل رد جديداً\n";
        $finalInstructions .= "6. استخدم الرموز التعبيرية المناسبة \n";
        $finalInstructions .= "7. خاطب المستخدم باسمه '{$userName}' بشكل طبيعي\n";
        $finalInstructions .= "8. إذا لم تكن تعرف شيئاً، قل ذلك بصدق وقدم ما تعرفه\n";

        return $prompt . $identity . $rules . $contextSection . $typeGuidance . $finalInstructions;
    }

    /**
     * Build messages array for OpenAI API
     * 
     * Combines system prompt, chat history, and current user message
     * 
     * @param string $systemPrompt
     * @param string $userMessage
     * @param \Illuminate\Database\Eloquent\Collection $chatHistory
     * @return array
     */
    private function buildMessages(string $systemPrompt, string $userMessage, \Illuminate\Database\Eloquent\Collection $chatHistory): array
    {
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt]
        ];

        foreach ($chatHistory as $history) {
            $messages[] = ['role' => 'user', 'content' => $history->user_message];
            $messages[] = ['role' => 'assistant', 'content' => $history->ai_response];
        }

        $messages[] = ['role' => 'user', 'content' => $userMessage];

        return $messages;
    }

    /**
     * Call OpenAI API via OpenRouter
     * 
     * Sends messages to OpenRouter API with GPT-3.5-turbo model
     * and returns the AI response
     * 
     * @param array $messages
     * @return string
     * @throws \Exception
     */
    private function callOpenAI(array $messages): string
    {
        try {
            $apiKey = env('OPENAI_API_KEY');
            
            if (empty($apiKey)) {
                Log::error('OPENAI_API_KEY is empty');
                throw new \Exception('مفتاح API غير موجود');
            }

            Log::info('Calling OpenRouter API', [
                'model' => 'openai/gpt-3.5-turbo',
                'message_count' => count($messages)
            ]);

            $response = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                    'HTTP-Referer' => env('APP_URL'), // خلاص ما تحتاج القيمة الافتراضية
                    'X-Title' => 'Wa\'ei AI Assistant'
                ])
                ->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => 'openai/gpt-3.5-turbo',
                    'messages' => $messages,
                    'temperature' => 0.85,
                    'max_tokens' => 600,
                    'top_p' => 0.9,
                    'frequency_penalty' => 0.6,
                    'presence_penalty' => 0.6
                ]);

            if ($response->successful()) {
                $data = $response->json();
                
                if (isset($data['choices'][0]['message']['content'])) {
                    $content = $data['choices'][0]['message']['content'];
                    Log::info('OpenRouter Response Success', [
                        'length' => strlen($content)
                    ]);
                    return $content;
                } else {
                    Log::error('OpenRouter Response Missing Content', [
                        'response' => $data
                    ]);
                    throw new \Exception('استجابة غير متوقعة');
                }
            }

            $statusCode = $response->status();
            $errorBody = $response->body();
            
            Log::error('OpenRouter API Error', [
                'status' => $statusCode,
                'body' => $errorBody
            ]);

            if ($statusCode === 401) {
                throw new \Exception('مفتاح API غير صحيح');
            } elseif ($statusCode === 429) {
                throw new \Exception('تم تجاوز حد الاستخدام');
            } elseif ($statusCode === 402) {
                throw new \Exception('رصيد غير كافٍ');
            } else {
                throw new \Exception('فشل في الاتصال (خطأ ' . $statusCode . ')');
            }
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('OpenAI Call Exception: ' . $e->getMessage());
            throw new \Exception('فشل في الاتصال بالذكاء الاصطناعي: ' . $e->getMessage());
        }
    }

    /**
     * Generate fallback response when AI is unavailable
     * 
     * Creates contextual responses based on message keywords
     * 
     * @param string $message
     * @param User|null $user
     * @param string $contextType
     * @return string
     */
    private function generateFallbackResponse(string $message, ?User $user, string $contextType): string
    {
        $userName = $user->name ?? 'المستخدم';
        $msg = strtolower($message);
        
        if (strpos($msg, 'مزاج') !== false || strpos($msg, 'حالتي') !== false) {
            return "مرحباً {$userName}!\n\n" .
                   "أتفهم رغبتك في معرفة حالتك المزاجية. حالياً، لا أملك بيانات كافية عن مزاجك اليوم.\n\n" .
                   "**نصيحتي:** خذ دقيقة للتنفس العميق (4 أنفاس شهيق، 4 حبس، 6 زفير).\n" .
                   "**اقتراح:** سجل حالتك المزاجية الآن من زر 'كيف تشعر اليوم؟' في لوحة التحكم.\n\n" .
                   "أنا هنا لدعمك في أي وقت!";
        }
        
        if (strpos($msg, 'مهمة') !== false || strpos($msg, 'مهام') !== false || strpos($msg, 'إنتاج') !== false) {
            return "مرحباً {$userName}!\n\n" .
                   "من رائع أن تتابع مهامك وإنتاجيتك!\n\n" .
                   "**نصائح لتحسين الإنتاجية:**\n" .
                   "1. ابدأ بأصعب مهمة في الصباح (قاعدة 'أكل الضفدع')\n" .
                   "2. قسم المهام الكبيرة إلى خطوات صغيرة\n" .
                   "3. استخدم تقنية 'بومودورو' (25 دقيقة عمل، 5 دقيقة راحة)\n" .
                   "4. حدد أولوياتك باستخدام مصفوفة 'أيزنهاور'\n" .
                   "5. كافئ نفسك عند إنجاز المهام\n\n" .
                   "هل تريد مساعدة في تنظيم مهامك الحالية؟";
        }
        
        if (strpos($msg, 'هدف') !== false || strpos($msg, 'إنجاز') !== false) {
            return "مرحباً {$userName}!\n\n" .
                   "الأهداف هي البوصلة التي توجه حياتنا!\n\n" .
                   "**خطوات ذكية لتحقيق أهدافك:**\n" .
                   "1. اكتب أهدافك بشكل واضح ومحدد\n" .
                   "2. قسم كل هدف إلى أهداف فرعية صغيرة\n" .
                   "3. حدد مواعيد نهائية لكل هدف\n" .
                   "4. تابع تقدمك يومياً\n" .
                   "5. احتفل بإنجازاتك مهما كانت صغيرة\n\n" .
                   "تذكر: 'الرحلة تبدأ بخطوة'";
        }
        
        if (strpos($msg, 'تفريغ') !== false || strpos($msg, 'أفكار') !== false) {
            return "مرحباً {$userName}!\n\n" .
                   "تفريغ الأفكار من أجمل العادات الصحية!\n\n" .
                   "**نصائح للتفريغ العقلي:**\n" .
                   "1. اكتب كل ما يخطر ببالك دون فلترة\n" .
                   "2. لا تحكم على أفكارك، فقط اكتبها\n" .
                   "3. بعد الكتابة، صنف الأفكار إلى (مهمة، عادية، غير مهمة)\n" .
                   "4. حوّل الأفكار المهمة إلى مهام\n" .
                   "5. راجع تفريغاتك أسبوعياً\n\n" .
                   "هل لديك فكرة تريد تفريغها الآن؟ ";
        }
        
        return "مرحباً {$userName}!\n\n" .
               "شكراً على سؤالك. أنا هنا لمساعدتك في كل ما يخص وعيك وإنتاجيتك.\n\n" .
               "**ما يمكنني مساعدتك فيه:**\n" .
               "• تحليل حالتك المزاجية \n" .
               "• تنظيم مهامك وإنتاجيتك \n" .
               "• مراجعة أهدافك وإنجازاتك \n" .
               "• تفريغ أفكارك وعواطفك \n" .
               "• نصائح للتأمل والاسترخاء \n\n" .
               "أخبرني ما الذي تريد التحدث عنه اليوم؟ ";
    }

    /**
     * Generate motivational messages for task completion events
     * 
     * Creates encouraging messages when a user completes or uncompletes a task
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function generateMotivationalMessage(Request $request)
    {
        try {
            $request->validate([
                'event_title' => 'required|string|max:255',
                'action' => 'required|in:complete,uncomplete'
            ]);

            $user = Auth::user();
            $eventTitle = $request->event_title;
            $action = $request->action;

            if ($action === 'complete') {
                $message = "تهانينا! لقد أكملت '{$eventTitle}' بنجاح! استمر في هذا الزخم الإيجابي ";
            } else {
                $message = "أنت قادر على إكمال '{$eventTitle}'! لا تستسلم، النجاح ينتظرك";
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'title' => $action === 'complete' ? 'إنجاز!' : 'استمر!',
                    'message' => $message
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Motivational Message Error: ' . $e->getMessage());
            
            $fallback = $request->action === 'complete' 
                ? ['title' => 'إنجاز!', 'message' => "تهانينا على إكمال '{$request->event_title}'!"]
                : ['title' => 'استمر!', 'message' => "أنت قادر على إكمال '{$request->event_title}'. لا تستسلم!"];
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في توليد الرسالة',
                'data' => $fallback
            ], 500);
        }
    }

    /**
 * Generate personalized reflection message after task completion
 * 
 * Creates an encouraging, personalized message based on task category,
 * user name, and completion context
 * 
 * @param Request $request
 * @return \Illuminate\Http\JsonResponse
 */

    public function generateReflection(Request $request)
{
    try {
        $request->validate([
            'task_name' => 'required|string|max:255',
            'category' => 'nullable|string',
            'user_name' => 'nullable|string|max:100'
        ]);

        $taskName = $request->input('task_name');
        $category = $request->input('category', 'العقل');
        $userName = $request->input('user_name', 'المستخدم');

        try {
            $aiMessage = $this->generateReflectionWithAI($taskName, $category, $userName);
            
            return response()->json([
                'success' => true,
                'data' => [
                    'message' => $aiMessage,
                    'user_name' => $userName,
                    'task_name' => $taskName,
                    'category' => $category,
                    'ai_generated' => true
                ]
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('AI reflection failed, using fallback: ' . $e->getMessage());
            
            $fallbackMessage = $this->generateFallbackReflection($taskName, $category, $userName);
            
            return response()->json([
                'success' => true,
                'data' => [
                    'message' => $fallbackMessage,
                    'user_name' => $userName,
                    'task_name' => $taskName,
                    'category' => $category,
                    'ai_generated' => false,
                    'fallback' => true
                ]
            ]);
        }

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'message' => 'بيانات غير صحيحة',
            'errors' => $e->errors()
        ], 422);
    } catch (\Exception $e) {
        Log::error('Reflection Error: ' . $e->getMessage());
        
        $taskName = $request->input('task_name', 'المهمة');
        $category = $request->input('category', 'العقل');
        $userName = $request->input('user_name', 'المستخدم');
        
        return response()->json([
            'success' => true,
            'data' => [
                'message' => $this->generateFallbackReflection($taskName, $category, $userName),
                'user_name' => $userName,
                'task_name' => $taskName,
                'category' => $category,
                'ai_generated' => false,
                'fallback' => true
            ]
        ]);
    }
}

/**
 * Generate reflection message using OpenAI
 * 
 * @param string $taskName
 * @param string $category
 * @param string $userName
 * @return string
 * @throws \Exception
 */
private function generateReflectionWithAI(string $taskName, string $category, string $userName): string
{
    try {
        $systemPrompt = "أنت مساعد ذكي ومتعاطف متخصص في التحفيز والإيجابية.\n" .
                        "مهمتك: توليد رسالة تأمل مخصصة للمستخدم بعد إكمال مهمة.\n\n" .
                        "**قواعد الكتابة:**\n" .
                        "1. استخدم اسم المستخدام ('{$userName}') في بداية الرسالة\n" .
                        "2. اذكر اسم المهمة ('{$taskName}') بشكل طبيعي\n" .
                        "3. اربط المهمة بفئة: '{$category}'\n" .
                        "4. كن مشجعاً وداعماً بأسلوب إنساني\n" .
                        "5. استخدم لغة عربية فصحى مع لمسات دافئة\n" .
                        "6. أضف سؤالاً تأملياً في النهاية\n" .
                        "7. لا تتجاوز 50 كلمة\n\n" .
                        "**أمثلة على الأسلوب المطلوب:**\n" .
                        "- '{$userName}، جسدك يتحدث إليك من خلال '{$taskName}'. استمع إليه، فهو يعرف طريق الصحة. كيف تشعرين الآن؟'\n" .
                        "- '{$userName}، عقلك يتوسع مع كل تمرين مثل '{$taskName}'. استمتعي بهذا النمو! كيف هو شعورك الداخلي؟'";

        $userPrompt = "أنشئ رسالة تأمل فريدة للمستخدم '{$userName}' بعد إكمال مهمة '{$taskName}' من فئة '{$category}'.\n" .
                      "اجعل الرسالة شخصية ومخصصة بالكامل، لا تستخدم عبارات عامة.";

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt]
        ];

        $response = $this->callOpenAI($messages);
        
        $response = trim($response);
        
        if (!str_starts_with($response, $userName)) {
            $response = $userName . '، ' . $response;
        }
        
        return $response;

    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('AI Reflection Generation Failed: ' . $e->getMessage());
        throw new \Exception('فشل توليد رسالة التأمل: ' . $e->getMessage());
    }
}

    /**
     * توليد نص عبر مزود الذكاء الاصطناعي الحالي، أو fallback محلي صادق.
     * يرجع [النص، المصدر] حيث المصدر ai أو local_fallback.
     */
    private function generateTextWithFallback(string $systemPrompt, string $userPrompt, string $fallback): array
    {
        try {
            $text = trim($this->callOpenAI([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ]));

            if ($text !== '') {
                return [$text, 'ai'];
            }
        } catch (\Exception $e) {
            Log::warning('AI generation failed, using local fallback: ' . $e->getMessage());
        }

        return [$fallback, 'local_fallback'];
    }

    private function aiResponse(array $data, string $source)
    {
        $data['source'] = $source;
        $data['ai_generated'] = $source === 'ai';
        $data['fallback'] = $source !== 'ai';

        return response()->json(['success' => true, 'data' => $data]);
    }

    /** رسالة تأمل محلية عند غياب الذكاء الاصطناعي. */
    private function generateFallbackReflection(string $taskName, string $category, string $userName): string
    {
        $templates = [
            "{$userName}، إنجازك «{$taskName}» خطوة حقيقية في {$category}. لاحظ شعورك الآن، ودع هذا الزخم يحملك للخطوة التالية بهدوء.",
            "{$userName}، أكملت «{$taskName}» وهذا يعني أنك اخترت نفسك اليوم في {$category}. ما أصغر خطوة تالية تريدها؟",
            "{$userName}، «{$taskName}» صارت خلفك، وبقي أثرها في {$category}. خذ نفسا عميقا واحتفل بهذا التقدم الصغير.",
        ];

        return $templates[abs(crc32($taskName . $category)) % count($templates)];
    }

    public function generateNotification(Request $request)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:120',
            'message' => 'nullable|string|max:500',
            'type' => 'nullable|string|max:50',
        ]);

        $user = Auth::user();
        $fallback = 'مرحبا ' . $user->name . '، خذ لحظة لمراجعة مهامك اليوم واختر خطوة صغيرة واحدة تبدأ بها الآن.';
        [$message, $source] = $this->generateTextWithFallback(
            'أنت مساعد وعي. اكتب إشعارا عربيا قصيرا ومشجعا في جملة أو جملتين دون مبالغة.',
            'نوع الإشعار: ' . ($validated['type'] ?? 'تذكير') . '، العنوان: ' . ($validated['title'] ?? '') . '، السياق: ' . ($validated['message'] ?? ''),
            $fallback
        );

        return $this->aiResponse([
            'title' => $validated['title'] ?? 'وعي',
            'message' => $message,
        ], $source);
    }

    public function analyzeMood(Request $request)
    {
        $validated = $request->validate([
            'mood' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:500',
        ]);

        $user = Auth::user();
        $recent = Mood::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();
        $fallback = 'سجلت مزاجك ' . $recent . ' مرة في آخر سبعة أيام. الاستمرارية نفسها وعي: لاحظ ما يرفع طاقتك وما يستنزفها، وكرر الأول بجرعات صغيرة.';
        [$analysis, $source] = $this->generateTextWithFallback(
            'أنت مساعد وعي. حلل المزاج بلطف ودون تشخيص طبي، وقدم اقتراحا عمليا واحدا بالعربية.',
            'المزاج الحالي: ' . ($validated['mood'] ?? 'غير محدد') . '، ملاحظة المستخدم: ' . ($validated['note'] ?? '') . '، عدد تسجيلات آخر أسبوع: ' . $recent,
            $fallback
        );

        return $this->aiResponse(['analysis' => $analysis], $source);
    }

    public function suggestTasks(Request $request)
    {
        $validated = $request->validate([
            'goal' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:50',
        ]);

        $fallbackList = [
            'اكتب أهم ثلاث مهام لليوم ورتبها بالأولوية',
            'أنجز مهمة صغيرة لا تتجاوز عشر دقائق الآن',
            'راجع مهام الغد قبل نهاية اليوم',
        ];
        [$text, $source] = $this->generateTextWithFallback(
            'أنت مساعد وعي. اقترح ثلاث مهام عربية قصيرة وقابلة للتنفيذ، كل مهمة في سطر.',
            'الهدف: ' . ($validated['goal'] ?? 'تنظيم اليوم') . '، الفئة: ' . ($validated['category'] ?? 'عام'),
            implode("\n", $fallbackList)
        );

        $suggestions = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text))));

        return $this->aiResponse(['suggestions' => $suggestions ?: $fallbackList], $source);
    }

    public function getMotivationalQuote(Request $request)
    {
        $quotes = [
            'الخطوة الصغيرة اليوم أصدق من خطة كبيرة مؤجلة.',
            'وعيك بنفسك بداية كل تغيير حقيقي.',
            'لا تنتظر الحماس؛ ابدأ صغيرا وسيأتي الزخم.',
            'تقدمك البطيء ما زال تقدما ما دمت مستمرا.',
        ];
        $fallback = $quotes[(int) date('z') % count($quotes)];
        [$quote, $source] = $this->generateTextWithFallback(
            'اكتب عبارة تحفيزية عربية واحدة قصيرة وأصلية دون نسبة لقائل.',
            'عبارة لبداية يوم منتج وهادئ',
            $fallback
        );

        return $this->aiResponse(['quote' => $quote], $source);
    }

    public function mentalTraining(Request $request)
    {
        $validated = $request->validate([
            'type' => 'nullable|string|max:50',
        ]);

        $steps = [
            'اجلس بظهر مستقيم وأرخ كتفيك',
            'استنشق ببطء لأربع عدات',
            'احبس النفس لعدتين',
            'ازفر ببطء لست عدات',
            'كرر خمس مرات ولاحظ جسدك دون حكم',
        ];
        [$exercise, $source] = $this->generateTextWithFallback(
            'أنت مدرب يقظة ذهنية. قدم تمرينا عربيا قصيرا وآمنا في خطوات مرقمة.',
            'نوع التمرين: ' . ($validated['type'] ?? 'تنفس وتهدئة'),
            implode("\n", $steps)
        );

        return $this->aiResponse(['exercise' => $exercise, 'steps' => $steps], $source);
    }

    public function weeklyReview(Request $request)
    {
        $user = Auth::user();
        $since = now()->subDays(7);
        $stats = [
            'tasks_total' => Task::where('user_id', $user->id)->where('created_at', '>=', $since)->count(),
            'tasks_completed' => Task::where('user_id', $user->id)->where('is_completed', true)->where('updated_at', '>=', $since)->count(),
            'mood_entries' => Mood::where('user_id', $user->id)->where('created_at', '>=', $since)->count(),
            'achievements' => Achievement::where('user_id', $user->id)->where('created_at', '>=', $since)->count(),
        ];
        $fallback = 'في آخر سبعة أيام أنجزت ' . $stats['tasks_completed'] . ' من ' . $stats['tasks_total']
            . ' مهمة، وسجلت مزاجك ' . $stats['mood_entries'] . ' مرة. راجع ما نجح وكرره، وخفف ما أثقلك دون جلد ذات.';
        [$review, $source] = $this->generateTextWithFallback(
            'أنت مساعد وعي. اكتب مراجعة أسبوعية عربية موجزة ومشجعة بناء على الأرقام فقط دون اختراع بيانات.',
            'إحصائيات الأسبوع: ' . json_encode($stats, JSON_UNESCAPED_UNICODE),
            $fallback
        );

        return $this->aiResponse(['review' => $review, 'stats' => $stats], $source);
    }

    public function retryChat(Request $request)
    {
        $validated = $request->validate([
            'message' => 'nullable|string|max:1000',
            'history_id' => 'nullable|integer',
            'context' => 'nullable|string|max:50',
        ]);

        $user = Auth::user();
        $message = $validated['message'] ?? null;

        if (!empty($validated['history_id'])) {
            $previous = AIChatHistory::where('user_id', $user->id)->find($validated['history_id']);
            if (!$previous) {
                return response()->json(['success' => false, 'message' => 'المحادثة غير موجودة'], 404);
            }
            $message = $previous->user_message;
        }

        if (!$message) {
            return response()->json([
                'success' => false,
                'message' => 'بيانات غير صحيحة',
                'errors' => ['message' => ['أرسل رسالة أو معرف محادثة سابقة']],
            ], 422);
        }

        $context = $validated['context'] ?? 'general';
        [$response, $source] = $this->generateTextWithFallback(
            'أنت مساعد وعي، أجب بالعربية بلطف وإيجاز ودون تشخيص طبي.',
            $message,
            $this->generateFallbackResponse($message, $user, $context)
        );

        AIChatHistory::create([
            'user_id' => $user->id,
            'user_message' => $message,
            'ai_response' => $response,
            'context' => $context,
        ]);

        return $this->aiResponse(['response' => $response, 'context_used' => $context], $source);
    }

    public function getHistory(Request $request)
    {
        $validated = $request->validate([
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $history = AIChatHistory::where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->limit($validated['limit'] ?? 50)
            ->get(['id', 'user_message', 'ai_response', 'context', 'created_at']);

        return response()->json(['success' => true, 'data' => ['history' => $history]]);
    }

    public function deleteHistory(int $id)
    {
        $deleted = AIChatHistory::where('user_id', Auth::id())->whereKey($id)->delete();

        if (!$deleted) {
            return response()->json(['success' => false, 'message' => 'المحادثة غير موجودة'], 404);
        }

        return response()->json(['success' => true, 'message' => 'تم حذف المحادثة']);
    }
}
