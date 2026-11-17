<?php

namespace App\Services\Assistant;

use App\Models\User;

/**
 * Stands in for the AI service while Masari is a prototype, so the whole conversation can be
 * tried without an API key. Majors, careers and admission are still answered from Masari data
 * by CatalogAssistant. Anything else gets a scripted study reply chosen by keyword, ending in
 * a follow-up question, the way the connected companion would behave. Nothing leaves Masari.
 */
class PrototypeAssistant implements AssistantDriver
{
    private const TOPICS = [
        'exams' => ['exam', 'test', 'revis', 'quiz', 'اختبار', 'امتحان', 'مراجع', 'مذاكر'],
        'time' => ['time', 'schedule', 'busy', 'late', 'وقت', 'جدول', 'تأخر', 'متأخر'],
        'motivation' => ['motivat', 'bored', 'tired', 'lazy', 'focus', 'حماس', 'ملل', 'تعب', 'تركيز'],
        'choice' => ['choose', 'which major', 'decide', 'future', 'اختار', 'أختار', 'تخصص', 'مستقبل'],
        'subject' => ['math', 'physics', 'chemistry', 'biology', 'english', 'arabic', 'رياضيات', 'فيزياء', 'كيمياء', 'أحياء', 'انجليزي', 'إنجليزي'],
    ];

    public function __construct(private CatalogAssistant $catalog) {}

    public function isDemo(): bool
    {
        return true;
    }

    public function reply(string $message, ?User $user, array $history = []): array
    {
        $fromMasari = $this->catalog->reply($message, $user, $history);
        if ($fromMasari['tag'] !== 'unknown') {
            return $fromMasari;
        }
        $text = mb_strtolower($message);
        $topic = collect(self::TOPICS)->search(fn (array $words) => collect($words)->contains(fn ($w) => str_contains($text, $w)));

        return ['role' => 'assistant', 'links' => [], 'source' => null, 'tag' => 'prototype', 'text' => match ($topic) {
            'exams' => __('For an exam, start with past papers and your own notes, then the topics you find hardest. When is the exam?'),
            'time' => __('Try two short slots a week for each subject, written into your day like a class. Which subject takes most of your time now?'),
            'motivation' => __('Motivation usually follows progress. Pick one small task you can finish in 20 minutes and start there. What have you been putting off?'),
            'choice' => __('You do not have to decide today. What you enjoy studying is the best hint. Which subject do you look forward to?'),
            'subject' => __('For that subject, explain one idea out loud without your notes, then check what you missed. Which part of it is hardest for you?'),
            default => __('I am a prototype, so my answers are scripted for now. Is this about a subject, an exam, or choosing a major?'),
        }];
    }
}
