<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of a Kuwait University requirement or formula. Rules are never edited in place: a
 * change is saved as a new version and the old one is kept, so a saved result can always name the
 * exact rule it was checked against.
 *
 * An admission rule for a major keeps its weights and minimums in rule_definition; the accessors
 * below let the rest of the site read them by name.
 */
class KuRule extends Model
{
    use Localized;

    public const GENERAL_MINIMUM = 'admission.general-minimum';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rule_definition' => 'array', 'approved_at' => 'datetime'];
    }

    public function majors()
    {
        return $this->belongsToMany(Major::class, 'ku_rule_major', 'rule_id', 'major_id');
    }

    public function colleges()
    {
        return $this->belongsToMany(College::class, 'ku_rule_college', 'rule_id', 'college_id');
    }

    public function sources()
    {
        return $this->belongsToMany(KuSource::class, 'ku_rule_source', 'rule_id', 'source_id')->withPivot('page_or_section');
    }

    public function getWeightsAttribute(): array
    {
        return $this->rule_definition['weights'] ?? [];
    }

    public function getMinSchoolAttribute(): ?float
    {
        return isset($this->rule_definition['min_school']) ? (float) $this->rule_definition['min_school'] : null;
    }

    public function getMinTestsAttribute(): ?array
    {
        return $this->rule_definition['min_tests'] ?? null;
    }

    public function getPlacementTestsAttribute(): ?array
    {
        return $this->rule_definition['placement_tests'] ?? null;
    }

    /**
     * The high-school streams the college admits. Null means the rule does not say.
     *
     * @return array<int,string>|null
     */
    public function getStreamsAttribute(): ?array
    {
        return $this->rule_definition['streams'] ?? null;
    }

    /** The stream whose minimum to apply every applicant must reach, where the college sets one for all. */
    public function getMinAsAttribute(): ?string
    {
        return $this->rule_definition['min_as'] ?? null;
    }

    public function getNotesEnAttribute(): ?string
    {
        return $this->rule_definition['notes_en'] ?? null;
    }

    public function getNotesArAttribute(): ?string
    {
        return $this->rule_definition['notes_ar'] ?? null;
    }

    public function getIsDemoAttribute(): bool
    {
        return (bool) ($this->rule_definition['is_demo'] ?? false);
    }

    /** The academic year the rule applies to, under the name the pages already use. */
    public function getCycleAttribute(): string
    {
        return $this->academic_year;
    }

    /** Where the rule comes from: the link of its first source, or that source's title. */
    public function getSourceAttribute(): ?string
    {
        $source = $this->sources->first(fn (KuSource $source) => filled($source->public_url)) ?? $this->sources->first();

        return $source?->public_url ?: $source?->title;
    }

    /** The approved rule that sets the minimum percentage to apply, by stream. */
    public static function generalMinimum(): ?self
    {
        return self::where('rule_key', self::GENERAL_MINIMUM)->where('status', 'approved')->latest('version_number')->first();
    }

    /**
     * Publishes an admission rule for a major. When it differs from the current one, a new version
     * is saved and the current one is kept as superseded; an identical rule changes nothing.
     *
     * @param  array<string,mixed>  $definition  weights, min_school, min_tests, placement_tests, streams, min_as, notes_en, notes_ar, is_demo
     */
    public static function publishForMajor(Major $major, string $year, array $definition, ?string $source = null, ?User $approver = null): self
    {
        $definition = ['weights' => $definition['weights'] ?? [], 'min_school' => $definition['min_school'] ?? null, 'min_tests' => $definition['min_tests'] ?? null,
            'placement_tests' => $definition['placement_tests'] ?? null, 'streams' => $definition['streams'] ?? null, 'min_as' => $definition['min_as'] ?? null,
            'notes_en' => $definition['notes_en'] ?? null, 'notes_ar' => $definition['notes_ar'] ?? null,
            'is_demo' => (bool) ($definition['is_demo'] ?? false)];
        $current = $major->rule()->first();
        if ($current && $current->academic_year === $year && $current->rule_definition == $definition) {
            $rule = $current;
        } else {
            $key = 'admission.major.'.$major->id;
            $current?->update(['status' => 'superseded']);
            $rule = self::create([
                'rule_key' => $key, 'rule_type' => 'admission', 'academic_year' => $year, 'scope' => 'major',
                'version_number' => (int) self::where('rule_key', $key)->where('academic_year', $year)->max('version_number') + 1,
                'rule_definition' => $definition, 'status' => 'approved', 'approved_at' => now(), 'approved_by_user_id' => $approver?->id,
            ]);
            $rule->majors()->attach($major->id);
        }
        if (filled($source)) {
            $isUrl = str_starts_with($source, 'http');
            $found = KuSource::firstOrCreate($isUrl ? ['public_url' => $source] : ['title' => $source],
                ['title' => $isUrl ? 'Kuwait University admission rules' : $source, 'publisher' => 'Kuwait University', 'academic_year' => $year]);
            $rule->sources()->sync([$found->id]);
        } else {
            $rule->sources()->detach();
        }
        $major->unsetRelation('rule');

        return $rule;
    }
}
