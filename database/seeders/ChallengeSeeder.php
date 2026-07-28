<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Challenge;
use Illuminate\Support\Facades\DB;

class ChallengeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        
        DB::table('challenges')->delete();
        
        $challenges = [
            // Digital / Offline
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'ساعة بدون سوشال ميديا'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'لا هاتف أول 30 دقيقة صباحاً'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'إغلاق الهاتف قبل النوم بـ 30 دقيقة'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'سؤال "ليش" قبل فتح الهاتف'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'الامتناع عن Reels و Shorts'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'يوم بدون تيك توك'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'إغلاق الإشعارات (غير الضرورية)'],
            ['category' => 'digital', 'tag' => 'أوفلاين', 'title' => 'تحديد وقت السوشال ميديا (30-60 د)'],
            
            // Behavioral
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'الالتزام بمهمة رغم "المزاج السيء"'],
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'بدء مهمة مؤجلة لمدة 10 دقائق'],
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'وجبة واحدة بدون هاتف'],
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'النهوض من السرير فور الاستيقاظ'],
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'مراقبة اللسان (تجنب الكلام الزائد)'],
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'ترتيب البيئة (10 دقائق)'],
            ['category' => 'behavioral', 'tag' => 'تطوير عادات', 'title' => 'إنجاز مهمة واحدة بتركيز (30 د)'],
            
            // Inner / Spiritual
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'خلوة 10-15 دقيقة (هدوء وصمت)'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'صلاة واحدة (على الأقل) في وقتها'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'ورد القرآن (ولو صفحة بتركيز)'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'أذكار الصباح والمساء'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'قيام الليل (ولو ركعتين)'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'تجديد النية في العمل اليومي'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'الاستغفار / الذكر (100 مرة)'],
            ['category' => 'inner', 'tag' => 'دينية', 'title' => 'تحدي ترك معصية صغيرة'],
            
            // Intellectual
            ['category' => 'intellectual', 'tag' => 'كتابة وتفكير', 'title' => 'كتابة 3 نعم (امتنان)'],
            ['category' => 'intellectual', 'tag' => 'كتابة وتفكير', 'title' => 'تفريغ الأفكار (5 دقائق كتابة)'],
            ['category' => 'intellectual', 'tag' => 'كتابة وتفكير', 'title' => 'نقد محتوى تافه (كتابة فكرة)'],
            ['category' => 'intellectual', 'tag' => 'كتابة وتفكير', 'title' => 'قراءة مقال أو كتاب هادف'],
            ['category' => 'intellectual', 'tag' => 'كتابة وتفكير', 'title' => 'تقييم اليوم'],
            
            // Physical
            ['category' => 'physical', 'tag' => 'صحة وجسد', 'title' => 'تحدي الماء أولاً'],
            ['category' => 'physical', 'tag' => 'صحة وجسد', 'title' => 'تحدي الـ 10 دقائق حركة'],
            ['category' => 'physical', 'tag' => 'صحة وجسد', 'title' => 'تحدي لا سكر مضاف ليوم'],
            ['category' => 'physical', 'tag' => 'صحة وجسد', 'title' => 'تحدي المضغ الواعي'],
            ['category' => 'physical', 'tag' => 'صحة وجسد', 'title' => 'تحدي إيقاف الأكل قبل النوم بـ 3 ساعات'],
            ['category' => 'physical', 'tag' => 'صحة وجسد', 'title' => 'تحدي الخضار في كل وجبة'],
        ];
        
        foreach ($challenges as $challenge) {
            Challenge::create($challenge);
        }
        
        $this->command->info('تم إضافة ' . count($challenges) . ' تحديات بنجاح!');
    }
}