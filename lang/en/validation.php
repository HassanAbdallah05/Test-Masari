<?php

// Only friendlier field names; messages fall back to the framework defaults.
return array_merge(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'), [
    'attributes' => [
        'school_percentage' => 'high-school percentage', 'apt_english' => 'English aptitude score',
        'apt_math' => 'mathematics aptitude score', 'apt_chemistry' => 'chemistry aptitude score',
        'name_en' => 'English name', 'name_ar' => 'Arabic name', 'title_en' => 'English title', 'title_ar' => 'Arabic title',
        'college_id' => 'college', 'privacy' => 'privacy notice',
    ],
]);
