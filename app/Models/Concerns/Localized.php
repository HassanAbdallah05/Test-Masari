<?php

namespace App\Models\Concerns;

trait Localized
{
    /** Value of a bilingual column in the current interface language, falling back to the other one. */
    public function t(string $field): mixed
    {
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
        $other = $locale === 'ar' ? 'en' : 'ar';

        return $this->{"{$field}_{$locale}"} ?: $this->{"{$field}_{$other}"};
    }
}
