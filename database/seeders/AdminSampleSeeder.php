<?php

namespace Database\Seeders;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\DataUpdate;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample records for the admin review pages: data updates in every review status, and replies a
 * student reported as incorrect. They are made up for demonstration and can be run again safely.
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

        $student = User::where('email', 'graduate@masari.test')->first();
        if (! $student || Conversation::where('user_id', $student->id)->where('title', 'Sample chat for reported replies')->exists()) {
            return;
        }
        $chat = Conversation::create(['user_id' => $student->id, 'title' => 'Sample chat for reported replies']);
        foreach ([
            ['Which majors are linked to the Data Analyst career?', 'Data Analyst is linked to Law in Masari.', 'pending', 1],
            ['ما التخصصات الموجودة في كلية العلوم؟', 'لا توجد تخصصات في كلية العلوم داخل مساري.', 'pending', 3],
            ['Can I compare two majors side by side?', 'Masari cannot compare majors.', 'reviewed', 8],
            ['Where do I find my saved majors?', 'Saved majors are on the Careers page.', 'reviewed', 12],
        ] as [$question, $reply, $status, $daysAgo]) {
            ChatMessage::create(['conversation_id' => $chat->id, 'sender_role' => 'student', 'content' => $question, 'sent_at' => now()->subDays($daysAgo)]);
            ChatMessage::create(['conversation_id' => $chat->id, 'sender_role' => 'agent', 'content' => $reply, 'sent_at' => now()->subDays($daysAgo),
                'reported_at' => now()->subDays($daysAgo), 'report_status' => $status]);
        }
    }
}
