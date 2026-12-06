<?php

namespace Database\Seeders;

use App\Models\ActivityTag;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\DataUpdate;
use App\Models\KuSource;
use App\Models\Major;
use App\Models\MajorTagLink;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample records for the admin review pages: data updates, interest tags and tag links in every
 * review status, the sources the KU Update Agent watches, and replies a student reported as incorrect. They are made up for demonstration and can be run again safely.
 */
class AdminSampleSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();

        foreach ([
            ['Career list refresh', 'تحديث قائمة المهن', 'Manual entry by the team', null, 'pending', 1, [
                ['entity' => 'Data Analyst', 'field' => 'Related majors', 'old' => '2 majors', 'new' => '3 majors'],
                ['entity' => 'Auditor', 'field' => 'Overview', 'old' => 'None', 'new' => 'Short description added'],
            ]],
            ['College descriptions in Arabic', 'أوصاف الكليات باللغة العربية', 'Manual entry by the team', null, 'approved', 6, [
                ['entity' => 'College of Science', 'field' => 'Description (Arabic)', 'old' => 'None', 'new' => 'Description added'],
                ['entity' => 'College of Law', 'field' => 'Description (Arabic)', 'old' => 'None', 'new' => 'Description added'],
            ]],
            ['Course names for engineering majors', 'أسماء مقررات تخصصات الهندسة', 'Spreadsheet from the team', 'storage/ku-updates/engineering-courses.xlsx', 'rejected', 9, [
                ['entity' => 'Civil Engineering', 'field' => 'Courses', 'old' => '5 courses', 'new' => '3 courses'],
            ]],
            ['Skills for communication majors', 'مهارات تخصصات الإعلام', 'Manual entry by the team', null, 'pending', 2, [
                ['entity' => 'Mass Communication', 'field' => 'Skills', 'old' => '4 skills', 'new' => '6 skills'],
            ]],
        ] as [$en, $ar, $source, $file, $status, $daysAgo, $changes]) {
            if (DataUpdate::where('title_en', $en)->exists()) {
                continue;
            }
            $update = DataUpdate::create(['title_en' => $en, 'title_ar' => $ar, 'source' => $source, 'file_ref' => $file, 'changes' => $changes, 'status' => $status]);
            $update->forceFill(['created_at' => now()->subDays($daysAgo)] + ($status === 'pending' ? [] : ['reviewed_by' => $admin?->id, 'reviewed_at' => now()->subDays($daysAgo - 1)]))->save();
        }

        $this->sources();
        $this->tags($admin);

        $this->reports('graduate@masari.test', 'Sample chat for reported replies', [
            ['Which majors are linked to the Data Analyst career?', 'Data Analyst is linked to Law in Masari.', 'pending', 1],
            ['ما التخصصات الموجودة في كلية العلوم؟', 'لا توجد تخصصات في كلية العلوم داخل مساري.', 'pending', 3],
            ['Can I compare two majors side by side?', 'Masari cannot compare majors.', 'reviewed', 8],
            ['Where do I find my saved majors?', 'Saved majors are on the Careers page.', 'reviewed', 12],
        ]);
        $this->reports('graduate@masari.test', 'Sample chat for reported replies: Grade 12', [
            ['Do I need a mathematics grade to apply for Computer Science?', 'No. Computer Science looks only at your English grade.', 'pending', 0],
            ['I like drawing and building things. Which major fits me?', 'You should study Law.', 'pending', 2],
            ['كيف أحسب معدلي المكافئ؟', 'لا يمكن حساب المعدل المكافئ في مساري.', 'pending', 4],
            ['What careers can I reach with Finance?', 'Finance leads to Financial Analyst and Auditor.', 'reviewed', 6],
        ]);
        $this->reports('graduate@masari.test', 'Sample chat for reported replies: KU student', [
            ['Where is the GPA calculator?', 'Masari does not have a GPA calculator.', 'pending', 1],
            ['هل أستطيع تغيير اللغة إلى العربية؟', 'مساري متاح باللغة الإنجليزية فقط.', 'pending', 5],
            ['Can you help me plan my study week?', 'I can only answer questions about admission.', 'reviewed', 10],
            ['How do I delete my account?', 'Accounts cannot be deleted.', 'reviewed', 15],
        ]);
    }

    /**
     * One sample chat whose replies the student reported as incorrect. Skipped when the student
     * is missing or the chat already exists.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: int}>  $exchanges  question, reported reply, review status, days ago
     */
    private function reports(string $email, string $title, array $exchanges): void
    {
        $student = User::where('email', $email)->first();
        if (! $student || Conversation::where('user_id', $student->id)->where('title', $title)->exists()) {
            return;
        }
        $chat = Conversation::create(['user_id' => $student->id, 'title' => $title]);
        foreach ($exchanges as [$question, $reply, $status, $daysAgo]) {
            $at = now()->subDays($daysAgo)->subHours(2);
            ChatMessage::create(['conversation_id' => $chat->id, 'sender_role' => 'student', 'content' => $question, 'sent_at' => $at]);
            ChatMessage::create(['conversation_id' => $chat->id, 'sender_role' => 'agent', 'content' => $reply, 'sent_at' => $at,
                'reported_at' => $at, 'report_status' => $status]);
        }
    }

    /** The official documents the KU Update Agent watches, for a database that does not have them yet. */
    private function sources(): void
    {
        foreach (array_slice(config('masari.sources'), 0, 5) as $source) {
            KuSource::firstOrCreate(['public_url' => $source['url']], ['title' => $source['title'], 'publisher' => $source['publisher']]);
        }
    }

    /**
     * Interest tags and their links to majors in every review state: the full sample vocabulary
     * when it is missing, then tags waiting or retired, and links waiting or rejected.
     */
    private function tags(?User $admin): void
    {
        if (ActivityTag::where('tag_name', 'Programming')->doesntExist()) {
            $this->call(ActivityTagSeeder::class);
        }
        if (ActivityTag::where('tag_name', 'Design')->exists()) {
            return;
        }
        $majors = Major::pluck('id', 'slug');
        $links = new ActivityTagSeeder;

        $design = ActivityTag::create(['tag_name' => 'Design', 'name_ar' => 'التصميم', 'keywords' => ['design', 'designing', 'drawing', 'تصميم', 'التصميم', 'رسم'],
            'status' => 'pending', 'added_reason' => 'Suggested because several students mentioned it and no tag matched.']);
        $links->link($design, $majors['civil-engineering'] ?? null, ['Structural Analysis'], 'pending', null);
        $links->link($design, $majors['mass-communication'] ?? null, ['Media Production'], 'pending', null);

        ActivityTag::create(['tag_name' => 'Video games', 'name_ar' => 'ألعاب الفيديو', 'keywords' => ['gaming', 'video games', 'ألعاب الفيديو'],
            'status' => 'retired', 'added_reason' => 'Sample vocabulary for the demonstration.', 'retired_reason' => 'Covered by the Programming tag.']);

        // Links to tags that are already active: two still waiting, two an administrator turned down.
        foreach ([
            ['Mathematics', 'finance', 'Business Statistics', 'pending'],
            ['Research and experiments', 'computer-science', 'Algorithms', 'pending'],
            ['Writing', 'law', 'Introduction to Law', 'rejected'],
            ['Media and content', 'psychology', 'General Psychology', 'rejected'],
        ] as [$name, $slug, $course, $status]) {
            $tag = ActivityTag::where('tag_name', $name)->first();
            $majorId = $majors[$slug] ?? null;
            if ($tag && $majorId && MajorTagLink::where(['major_id' => $majorId, 'tag_id' => $tag->id])->doesntExist()) {
                $links->link($tag, $majorId, [$course], $status, $admin);
            }
        }
    }
}
