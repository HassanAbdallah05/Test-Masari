<?php

// Option lists and questionnaire content. Labels are English keys translated through lang/ar.json.

$items = [
    // [dimension, English, Arabic]
    ['R', 'Repair a bicycle or a small machine', 'إصلاح دراجة أو آلة صغيرة'],
    ['I', 'Run an experiment to test an idea', 'إجراء تجربة لاختبار فكرة'],
    ['A', 'Write a short story or a poem', 'كتابة قصة قصيرة أو قصيدة'],
    ['S', 'Help a classmate understand a lesson', 'مساعدة زميل على فهم درس'],
    ['E', 'Lead a team on a school project', 'قيادة فريق في مشروع مدرسي'],
    ['C', 'Organise files and records', 'تنظيم الملفات والسجلات'],
    ['R', 'Assemble furniture from a plan', 'تركيب أثاث وفق مخطط'],
    ['I', 'Study how the human body fights disease', 'دراسة كيف يقاوم جسم الإنسان المرض'],
    ['A', 'Design a poster or a logo', 'تصميم ملصق أو شعار'],
    ['S', 'Volunteer with a community group', 'التطوع مع مجموعة في المجتمع'],
    ['E', 'Persuade people to support an idea', 'إقناع الآخرين بدعم فكرة'],
    ['C', 'Keep track of a budget', 'متابعة ميزانية'],
    ['R', 'Set up and test electronic equipment', 'تركيب واختبار أجهزة إلكترونية'],
    ['I', 'Solve a hard mathematics problem', 'حل مسألة رياضيات صعبة'],
    ['A', 'Play a musical instrument', 'العزف على آلة موسيقية'],
    ['S', 'Listen to a friend and give advice', 'الاستماع إلى صديق وتقديم النصيحة'],
    ['E', 'Start a small business', 'بدء مشروع تجاري صغير'],
    ['C', 'Check a document for errors', 'مراجعة مستند لاكتشاف الأخطاء'],
    ['R', 'Measure land for a building site', 'قياس أرض لموقع بناء'],
    ['I', 'Analyse data to find a pattern', 'تحليل بيانات لاكتشاف نمط'],
    ['A', 'Photograph and edit pictures', 'التقاط الصور وتعديلها'],
    ['S', 'Teach younger children a skill', 'تعليم مهارة لأطفال أصغر سناً'],
    ['E', 'Negotiate a price or a deal', 'التفاوض على سعر أو صفقة'],
    ['C', 'Enter data into a spreadsheet', 'إدخال بيانات في جدول'],
    ['R', 'Work with tools in a workshop', 'العمل بالأدوات في ورشة'],
    ['I', 'Read about a new scientific discovery', 'القراءة عن اكتشاف علمي جديد'],
    ['A', 'Plan the look of a room or a stage', 'تخطيط شكل غرفة أو مسرح'],
    ['S', 'Care for someone who is ill', 'رعاية شخص مريض'],
    ['E', 'Present a plan to an audience', 'عرض خطة أمام جمهور'],
    ['C', 'Follow a detailed procedure step by step', 'اتباع إجراء مفصل خطوة بخطوة'],
];

return [
    // Temporary: students enter with a name or email only, and the admin area opens with one click,
    // with no email or password check. Anyone who can reach the site can edit its data while this is on.
    // Set MASARI_OPEN_ACCESS=false before the site is shared or deployed.
    'open_access' => (bool) env('MASARI_OPEN_ACCESS', true),

    // The four AI functions of the agreed approach. They may share one provider but each has its own
    // prompt, context and backend permissions. None is connected to an AI API yet: 'demo' means a
    // transparent rule-based stand-in runs, 'manual' means an administrator does the work by hand.
    'ai' => [
        // How the assistant handles open questions about school and studying:
        //   prototype  scripted replies, no key, nothing leaves Masari (the default)
        //   claude     the Claude API, when ANTHROPIC_API_KEY is also set
        //   off        Masari data only
        'mode' => env('MASARI_AI_MODE', 'prototype'),
        'live' => env('MASARI_AI_MODE') === 'claude' && filled(env('ANTHROPIC_API_KEY')),
        'model' => env('MASARI_AI_MODEL', 'claude-opus-5-5'),
        'functions' => [
            'assistant' => ['label' => 'AI Assistant', 'mode' => 'demo'],
            'recommendations' => ['label' => 'Interest discovery in the chat (rule-based ranking)', 'mode' => 'demo'],
            'data_update' => ['label' => 'AI Data-Update Agent', 'mode' => 'manual'],
            'riasec_mapping' => ['label' => 'AI RIASEC Major Mapping', 'mode' => 'manual'],
        ],
    ],

    // What the companion asks after sign-up, in this order. For now it asks the grade level only.
    // Available: who, stage, stream, school_percentage, apt_english, apt_math, subjects, interests, goal, challenge.
    'companion' => [
        'questions' => ['stage'],
        // Whether students can pick a pixel companion. Off for now: everyone sees the normal Masari robot.
        'choose_pet' => (bool) env('MASARI_CHOOSE_PET', false),
        // The companions a student can pick from. The drawings are in resources/views/components/pet.blade.php.
        'pets' => [
            'robo' => ['name' => 'Robo', 'about' => 'A steady helper for every step.'],
            'owl' => ['name' => 'Hikma', 'about' => 'A wise owl for careful choices.'],
            'sprout' => ['name' => 'Nabta', 'about' => 'A small sprout for new beginnings.'],
            'cat' => ['name' => 'Mishmish', 'about' => 'A curious cat for exploring.'],
        ],
    ],

    // Interest discovery: broad topics the companion asks the student to narrow down, with the words that point to them.
    'discovery' => [
        'broad' => [
            'technology' => ['technology', 'tech', 'computers', 'computer', 'it', 'تكنولوجيا', 'التكنولوجيا', 'تقنية', 'التقنية', 'حاسوب', 'كمبيوتر'],
            'science' => ['science', 'sciences', 'علوم', 'العلوم'],
            'engineering' => ['engineering', 'engineer', 'هندسة', 'الهندسة'],
            'business' => ['commerce', 'economy', 'economics', 'اقتصاد', 'الاقتصاد'],
            'the humanities' => ['humanities', 'arts', 'art', 'history', 'culture', 'آداب', 'فن', 'الفن', 'تاريخ', 'ثقافة'],
            'health' => ['health', 'medicine', 'medical', 'صحة', 'الصحة', 'طب', 'الطب'],
        ],
    ],

    // What the assistant may ask Laravel to do (FR-28.7). Read-only or calculation actions only;
    // anything not listed here is refused. The GPA calculator is a candidate but is not built.
    'assistant' => [
        'actions' => ['major_details', 'major_requirements', 'transfer_requirements', 'compare_two_majors', 'career_paths', 'explain_recommendations', 'eligibility_summary'],
        'history_limit' => 40,
    ],

    // Stickers (from Stick It Up, MIT). Set MASARI_STICKERS=false to hide them everywhere.
    'stickers' => (bool) env('MASARI_STICKERS', false),

    // Facts taken from Kuwait University publications. Each carries its source; see 'sources' below.
    'admission' => [
        'cycle' => '2026/2027',
        // Minimum high-school percentage to apply, by stream (Kuwaiti students).
        'general_min' => ['science' => 70.0, 'arts' => 78.0],
        // Only Grade 12 students (or equivalent) and graduates may sit the Academic Aptitude Tests.
        'aptitude_stages' => ['grade12', 'graduate'],
        // Aptitude tests Masari asks students for. Majors that also count another test are not checked yet.
        'tests' => ['english', 'math'],
    ],

    'sources' => [
        ['title' => 'Required aptitude tests and weights for KU colleges, 2026/2027', 'publisher' => 'Kuwait University',
            'url' => 'https://www.ku.edu.kw/sites/default/files/2026-06/ku_colleges_rules%20%D8%B9%D8%B1%D8%A8%D9%8A.pdf'],
        ['title' => 'Required Academic Aptitude Tests for KU Colleges, 2025/2026', 'publisher' => 'Kuwait University',
            'url' => 'https://www.ku.edu.kw/sites/default/files/2025-05/Required%20Academic%20Aptitude%20Tests%20for%20KU%20Colleges25-26%20EN.pdf'],
        ['title' => 'Academic Aptitude Test FAQ (who may sit the tests, validity)', 'publisher' => 'KU Center of Evaluation and Measurement',
            'url' => 'https://cem.ku.edu.kw/faqs'],
        ['title' => 'Frequently Asked Questions on University Admission, 2025/2026 (minimum percentages)', 'publisher' => 'Kuwait University',
            'url' => 'https://www.ku.edu.kw/sites/default/files/2025-09/FAQNewApplicants%201.pdf'],
        ['title' => 'KU sets 70% admission minimum for science, 78% for arts streams (2026/2027)', 'publisher' => 'Kuwait Times',
            'url' => 'https://kuwaittimes.com/article/46136/kuwait/other-news/ku-sets-70-admission-minimum-for-science-78-for-arts-streams/'],
        ['title' => 'O*NET Interest Profiler (30-item Mini-IP)', 'publisher' => 'O*NET Resource Center',
            'url' => 'https://www.onetcenter.org/IP.html'],
        ['title' => 'O*NET Career Returns report (Pearson profile correspondence for occupations)', 'publisher' => 'O*NET Resource Center',
            'url' => 'https://www.onetcenter.org/reports/IP_Career_Returns.html'],
    ],

    'stages' => [
        'grade10' => 'Grade 10',
        'grade11' => 'Grade 11',
        'grade12' => 'Grade 12',
        'graduate' => 'High-school graduate',
        'ku' => 'Current KU student',
    ],

    'streams' => [
        'science' => 'Science stream',
        'arts' => 'Arts stream',
    ],

    'subjects' => ['Mathematics', 'Physics', 'Chemistry', 'Biology', 'Computer studies', 'Arabic', 'English',
        'History', 'Geography', 'Islamic studies', 'Economics', 'Art'],

    'interests' => ['Technology', 'Science and research', 'Health', 'Business', 'Law and society', 'Languages',
        'Media', 'Education', 'Engineering and building', 'Design'],

    'riasec' => [
        'R' => ['Realistic', 'Building, repairing and working with tools, machines or the outdoors.'],
        'I' => ['Investigative', 'Researching, analysing and solving scientific or mathematical problems.'],
        'A' => ['Artistic', 'Creating through writing, design, music or other forms of expression.'],
        'S' => ['Social', 'Teaching, helping, advising and caring for people.'],
        'E' => ['Enterprising', 'Leading, persuading, selling and starting projects.'],
        'C' => ['Conventional', 'Organising information, following procedures and working with detail.'],
    ],

    'questionnaire' => [
        // Demonstration items. The licensed O*NET Mini Interest Profiler content and its reviewed
        // Arabic translation replace this list before the assessment is released.
        'version' => 'demo-items-v1',
        'is_demo' => true,
        'scale' => ['Strongly dislike', 'Dislike', 'Unsure', 'Like', 'Strongly like'],
        // The activity tags each item points to, by item number. A sample mapping written by the team,
        // like the items themselves. An item with no entry tells Masari nothing about majors.
        'tags' => [
            1 => ['Electronics'], 2 => ['Research and experiments'], 3 => ['Writing', 'Reading and literature'], 4 => ['Understanding people'],
            5 => ['Business'], 6 => ['Accounting'], 7 => ['Building and construction'], 8 => ['Research and experiments'],
            9 => ['Media and content'], 10 => ['Understanding people'], 11 => ['Law and justice'], 12 => ['Accounting', 'Money and investing'],
            13 => ['Electronics', 'Networks and security'], 14 => ['Mathematics'], 16 => ['Understanding people'], 17 => ['Business', 'Money and investing'],
            18 => ['Accounting'], 19 => ['Building and construction'], 20 => ['Data analysis'], 21 => ['Media and content'],
            22 => ['Teaching'], 23 => ['Business', 'Law and justice'], 24 => ['Data analysis'], 25 => ['Building and construction'],
            26 => ['Research and experiments'], 27 => ['Media and content'], 28 => ['Understanding people'], 29 => ['Business'],
        ],
        'items' => array_map(
            fn ($row, $i) => ['id' => $i + 1, 'dim' => $row[0], 'en' => $row[1], 'ar' => $row[2]],
            $items, array_keys($items)
        ),
    ],
];
