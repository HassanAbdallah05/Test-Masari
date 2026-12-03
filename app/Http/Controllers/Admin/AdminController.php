<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityTag;
use App\Models\Career;
use App\Models\ChatMessage;
use App\Models\College;
use App\Models\DataUpdate;
use App\Models\KuRule;
use App\Models\Major;
use App\Models\MajorTagLink;
use App\Models\RiasecMapping;
use App\Models\Scholarship;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function dashboard()
    {
        return view('admin.dashboard', [
            'stats' => [
                ['label' => __('Colleges'), 'value' => College::count(), 'route' => 'admin.colleges'],
                ['label' => __('Majors'), 'value' => Major::count(), 'route' => 'admin.majors'],
                ['label' => __('Careers'), 'value' => Career::count(), 'route' => 'admin.careers'],
                ['label' => __('Scholarships'), 'value' => Scholarship::count(), 'route' => 'admin.scholarships'],
                ['label' => __('Majors awaiting verification'), 'value' => Major::where('is_sample', true)->count(), 'route' => 'admin.majors'],
                ['label' => __('Mappings awaiting review'), 'value' => RiasecMapping::where('status', 'pending')->count(), 'route' => 'admin.riasec'],
                ['label' => __('Data updates awaiting review'), 'value' => DataUpdate::where('status', 'pending')->count(), 'route' => 'admin.updates'],
            ],
            'updates' => DataUpdate::latest()->take(5)->get(),
            'mappings' => RiasecMapping::with('major')->where('status', 'pending')->take(4)->get(),
        ]);
    }

    // ── Colleges ─────────────────────────────────────────────────────────
    public function colleges()
    {
        return view('admin.colleges', ['colleges' => College::withCount('majors')->orderBy('name_en')->get()]);
    }

    public function saveCollege(Request $request, ?College $college = null)
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:160'], 'name_ar' => ['required', 'string', 'max:160'],
            'description_en' => ['nullable', 'string', 'max:600'], 'description_ar' => ['nullable', 'string', 'max:600'],
        ]);
        $college ? $college->update($data) : College::create($data);

        return $this->done('admin.colleges', __('College saved.'));
    }

    public function deleteCollege(College $college)
    {
        if ($college->majors()->exists()) {
            return back()->withErrors(['delete' => __('Move or delete this college\'s majors first.')]);
        }
        $college->delete();

        return $this->done('admin.colleges', __('College deleted.'));
    }

    // ── Majors ───────────────────────────────────────────────────────────
    public function majors()
    {
        return view('admin.majors', ['majors' => Major::with(['college', 'rule', 'mapping'])->withCount('careers')->orderBy('name_en')->get()]);
    }

    public function editMajor(?Major $major = null)
    {
        $major ??= new Major(['is_sample' => true]);
        $major->exists && $major->load(['courses', 'skills', 'careers', 'rule']);

        return view('admin.major-form', ['major' => $major, 'colleges' => College::orderBy('name_en')->get(), 'careers' => Career::orderBy('title_en')->get()]);
    }

    public function saveMajor(Request $request, ?Major $major = null)
    {
        $data = $request->validate([
            'college_id' => ['required', 'exists:colleges,id'],
            'name_en' => ['required', 'string', 'max:160'], 'name_ar' => ['required', 'string', 'max:160'],
            'field_en' => ['nullable', 'string', 'max:120'], 'field_ar' => ['nullable', 'string', 'max:120'],
            'summary_en' => ['nullable', 'string', 'max:300'], 'summary_ar' => ['nullable', 'string', 'max:300'],
            'overview_en' => ['nullable', 'string', 'max:2000'], 'overview_ar' => ['nullable', 'string', 'max:2000'],
            'courses' => ['nullable', 'string', 'max:4000'], 'skills' => ['nullable', 'string', 'max:4000'],
            'careers' => ['nullable', 'array'], 'careers.*' => ['exists:careers,id'],
            'verified' => ['nullable', 'boolean'],
            'transfer_en' => ['nullable', 'string', 'max:3000'], 'transfer_ar' => ['nullable', 'string', 'max:3000'], 'transfer_source' => ['nullable', 'string', 'max:255'],
            'related_subjects' => ['nullable', 'array'], 'related_subjects.*' => [Rule::in(config('masari.subjects'))],
            'related_interests' => ['nullable', 'array'], 'related_interests.*' => [Rule::in(config('masari.interests'))],
            'rule_cycle' => ['nullable', 'string', 'max:20'], 'rule_min_school' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rule_min_tests' => ['nullable', 'array'], 'rule_min_tests.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rule_weights' => ['nullable', 'array'], 'rule_weights.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rule_source' => ['nullable', 'string', 'max:190'], 'rule_demo' => ['nullable', 'boolean'],
        ]);

        $fields = collect($data)->only(['college_id', 'name_en', 'name_ar', 'field_en', 'field_ar', 'summary_en', 'summary_ar', 'overview_en', 'overview_ar', 'transfer_en', 'transfer_ar', 'transfer_source'])->all();
        $fields['is_sample'] = ! $request->boolean('verified');
        $fields['related_subjects'] = array_values($data['related_subjects'] ?? []);
        $fields['related_interests'] = array_values($data['related_interests'] ?? []);
        if ($major) {
            $major->update($fields);
        } else {
            $slug = Str::slug($data['name_en']) ?: Str::random(8);
            $major = Major::create($fields + ['slug' => Major::where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug]);
        }

        // Lines are "English | العربية".
        $lines = fn (string $text) => collect(preg_split('/\R/u', trim($text)))->map(fn ($line) => array_pad(array_map('trim', explode('|', $line, 2)), 2, null))->filter(fn ($pair) => filled($pair[0]));
        $major->skills()->delete();
        foreach ($lines($data['skills'] ?? '') as [$en, $ar]) {
            $major->skills()->create(['name_en' => $en, 'name_ar' => $ar ?: null]);
        }
        // A course already in the plan keeps its record and its place; a new one joins the plan as required until reviewed.
        $plan = $major->courses()->get()->keyBy('name_en');
        $kept = [];
        foreach ($lines($data['courses'] ?? '') as [$en, $ar]) {
            if ($course = $plan->get($en)) {
                $course->update(['name_ar' => $ar ?: $course->name_ar]);
            } else {
                $course = $major->courses()->create(
                    ['name_en' => $en, 'name_ar' => $ar ?: $en, 'course_code' => 'SAMPLE-'.Str::upper(Str::random(5)), 'credit_hours' => 3],
                    ['plan_version' => 'sample-1', 'course_category' => 'required', 'source_reference' => 'Entered by an administrator.'],
                );
            }
            $kept[] = $course->id;
        }
        $major->courses()->detach($plan->pluck('id')->diff($kept)->all());
        $major->careers()->sync($data['careers'] ?? []);

        $weights = collect($data['rule_weights'] ?? [])->filter(fn ($v) => $v !== null && (float) $v > 0)->map(fn ($v) => round($v / 100, 4));
        if ($request->filled('rule_cycle') && $weights->isNotEmpty()) {
            if (abs($weights->sum() - 1) > 0.001) {
                return back()->withInput()->withErrors(['rule_weights' => __('Rule weights must add up to 100%.')]);
            }
            // A changed rule is saved as a new version; the earlier version is kept, so saved results can still name it.
            $demo = $request->boolean('rule_demo');
            KuRule::publishForMajor($major, $data['rule_cycle'], [
                'weights' => $weights->all(), 'min_school' => $data['rule_min_school'] ?? null,
                'min_tests' => collect($data['rule_min_tests'] ?? [])->filter(fn ($v) => $v !== null && (float) $v > 0)->map(fn ($v) => (float) $v)->all() ?: null,
                'placement_tests' => $major->rule?->placement_tests,
                'is_demo' => $demo,
                'notes_en' => $demo ? 'Demonstration rule used to show how checks work. Not official KU criteria.' : $major->rule?->notes_en,
                'notes_ar' => $demo ? 'قاعدة تجريبية لتوضيح طريقة الفحص. ليست معايير رسمية لجامعة الكويت.' : $major->rule?->notes_ar,
            ], $data['rule_source'] ?? null, $request->user());
        }

        return $this->done('admin.majors', __('Major saved.'));
    }

    public function deleteMajor(Major $major)
    {
        $major->delete();

        return $this->done('admin.majors', __('Major deleted.'));
    }

    // ── Careers ──────────────────────────────────────────────────────────
    public function careers()
    {
        return view('admin.careers', ['careers' => Career::withCount('majors')->orderBy('title_en')->get()]);
    }

    public function editCareer(?Career $career = null)
    {
        $career ??= new Career;
        $career->exists && $career->load('majors');

        return view('admin.career-form', ['career' => $career, 'majors' => Major::orderBy('name_en')->get()]);
    }

    public function saveCareer(Request $request, ?Career $career = null)
    {
        $data = $request->validate([
            'title_en' => ['required', 'string', 'max:160'], 'title_ar' => ['required', 'string', 'max:160'],
            'category_en' => ['nullable', 'string', 'max:120'], 'category_ar' => ['nullable', 'string', 'max:120'],
            'overview_en' => ['nullable', 'string', 'max:1500'], 'overview_ar' => ['nullable', 'string', 'max:1500'],
            'responsibilities_en' => ['nullable', 'string', 'max:2000'], 'responsibilities_ar' => ['nullable', 'string', 'max:2000'],
            'skills_en' => ['nullable', 'string', 'max:2000'], 'skills_ar' => ['nullable', 'string', 'max:2000'],
            'majors' => ['nullable', 'array'], 'majors.*' => ['exists:majors,id'],
        ]);
        foreach (['responsibilities_en', 'responsibilities_ar', 'skills_en', 'skills_ar'] as $list) {
            $data[$list] = array_values(array_filter(array_map('trim', preg_split('/\R/u', $data[$list] ?? ''))));
        }
        $majors = $data['majors'] ?? [];
        unset($data['majors']);

        if ($career) {
            $career->update($data);
        } else {
            $slug = Str::slug($data['title_en']) ?: Str::random(8);
            $career = Career::create($data + ['slug' => Career::where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug]);
        }
        $career->majors()->sync($majors);

        return $this->done('admin.careers', __('Career saved.'));
    }

    public function deleteCareer(Career $career)
    {
        $career->delete();

        return $this->done('admin.careers', __('Career deleted.'));
    }

    // ── Scholarships ─────────────────────────────────────────────────────
    public function scholarships()
    {
        return view('admin.scholarships', ['scholarships' => Scholarship::orderBy('title_en')->get()]);
    }

    public function editScholarship(?Scholarship $scholarship = null)
    {
        return view('admin.scholarship-form', ['scholarship' => $scholarship ?? new Scholarship]);
    }

    public function saveScholarship(Request $request, ?Scholarship $scholarship = null)
    {
        $data = $request->validate([
            'title_en' => ['required', 'string', 'max:160'], 'title_ar' => ['required', 'string', 'max:160'],
            'provider_en' => ['nullable', 'string', 'max:160'], 'provider_ar' => ['nullable', 'string', 'max:160'],
            'summary_en' => ['nullable', 'string', 'max:600'], 'summary_ar' => ['nullable', 'string', 'max:600'],
            'eligibility_en' => ['nullable', 'string', 'max:2000'], 'eligibility_ar' => ['nullable', 'string', 'max:2000'],
            'deadline' => ['nullable', 'date'],
            // A record can only be marked as verified when it points at the page it was checked against.
            'url' => ['nullable', 'url:http,https', 'max:255', 'required_with:verified'],
            'verified' => ['nullable', 'boolean'],
        ], ['url.required_with' => __('Add the official page before marking this record as checked.')]);

        foreach (['eligibility_en', 'eligibility_ar'] as $list) {
            $data[$list] = array_values(array_filter(array_map('trim', preg_split('/\R/u', $data[$list] ?? ''))));
        }
        $data['stages'] = ['graduate'];   // scholarships in Masari are for high-school graduates
        $data['is_sample'] = ! $request->boolean('verified');
        unset($data['verified']);

        $scholarship ? $scholarship->update($data) : Scholarship::create($data);

        return $this->done('admin.scholarships', __('Scholarship saved.'));
    }

    public function deleteScholarship(Scholarship $scholarship)
    {
        $scholarship->delete();

        return $this->done('admin.scholarships', __('Scholarship deleted.'));
    }

    // ── RIASEC mapping review ────────────────────────────────────────────
    /**
     * Replies students reported as incorrect. An administrator sees the reported reply and the
     * question before it, and nothing else from the student's chats.
     */
    public function reports()
    {
        return view('admin.reports', ['reports' => ChatMessage::whereNotNull('reported_at')
            ->orderByRaw("case report_status when 'pending' then 0 else 1 end")->latest('reported_at')->limit(100)->get()]);
    }

    public function reviewReport(ChatMessage $message)
    {
        abort_unless($message->reported_at !== null, 404);
        $message->update(['report_status' => 'reviewed']);

        return $this->done('admin.reports', __('Report marked as reviewed.'));
    }

    /** Interest tags and the major links proposed for them, waiting ones first. */
    public function tags()
    {
        return view('admin.tags', [
            'tags' => ActivityTag::withCount('links')->orderByRaw("case status when 'pending' then 0 else 1 end")->orderBy('tag_name')->get(),
            'links' => MajorTagLink::with(['major', 'tag', 'approver'])->orderByRaw("case review_status when 'pending' then 0 else 1 end")->orderBy('major_id')->orderBy('tag_id')->get(),
        ]);
    }

    /** Activates or retires a tag. Retiring needs a written reason; a retired tag leaves the ranking at once. */
    public function reviewTag(Request $request, ActivityTag $tag)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['active', 'retired'])], 'reason' => ['required_if:decision,retired', 'nullable', 'string', 'max:500']]);
        $tag->update(['status' => $data['decision'], 'retired_reason' => $data['decision'] === 'retired' ? $data['reason'] : null]);

        return $this->done('admin.tags', $data['decision'] === 'active' ? __('Tag activated.') : __('Tag retired.'));
    }

    /** Approves or rejects the link between a major and a tag. Only approved links of active tags count in the ranking. */
    public function reviewLink(Request $request, Major $major, ActivityTag $tag)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        $approved = $data['decision'] === 'approved';
        $changed = MajorTagLink::where(['major_id' => $major->id, 'tag_id' => $tag->id])->update([
            'review_status' => $data['decision'], 'approved_at' => $approved ? now() : null, 'approved_by_user_id' => $approved ? $request->user()->id : null,
        ]);
        abort_unless($changed, 404);

        return $this->done('admin.tags', $approved ? __('Link approved.') : __('Link rejected. It is not used in the ranking.'));
    }

    public function riasec()
    {
        return view('admin.riasec', ['mappings' => RiasecMapping::with(['major.college', 'reviewer'])
            ->orderByRaw("case status when 'pending' then 0 when 'rejected' then 1 else 2 end")->get()]);
    }

    public function reviewRiasec(Request $request, RiasecMapping $mapping)
    {
        // Asking for a new proposal changes nothing else: an approved mapping stays active until its replacement is approved.
        if ($request->input('decision') === 'regenerate') {
            $mapping->forceFill(['regeneration_requested_at' => now()])->save();

            return $this->done('admin.riasec', __('Regeneration requested. The current mapping stays as it is until a new proposal is approved.'));
        }

        $rules = ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
        foreach (RiasecMapping::DIMS as $d) {
            $rules[$d] = ['required', 'integer', 'between:0,100'];
        }
        $data = $request->validate($rules);

        $mapping->fill(collect($data)->only(RiasecMapping::DIMS)->all());
        $mapping->status = $data['decision'];
        $mapping->reviewed_by = $request->user()->id;
        $mapping->reviewed_at = now();
        $mapping->regeneration_requested_at = null;
        $mapping->version = $mapping->version + ($mapping->isDirty(RiasecMapping::DIMS) ? 1 : 0);
        $mapping->save();

        return $this->done('admin.riasec', $data['decision'] === 'approved'
            ? __('Mapping approved. Recommendations will use it from now on.')
            : __('Mapping rejected and sent back for review.'));
    }

    // ── KU data updates ──────────────────────────────────────────────────
    public function updates()
    {
        return view('admin.updates', ['updates' => DataUpdate::with('reviewer')->latest()->get()]);
    }

    public function showUpdate(DataUpdate $update)
    {
        return view('admin.update-show', ['update' => $update->load('reviewer')]);
    }

    public function reviewUpdate(Request $request, DataUpdate $update)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        abort_unless($update->status === 'pending', 409);

        $update->forceFill(['status' => $data['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();

        return $this->done('admin.updates', $data['decision'] === 'approved'
            ? __('Update approved and recorded.')
            : __('Update rejected. Nothing was published.'));
    }

    /** Every approved write goes to the database first; cached catalogue data is then dropped. */
    private function done(string $route, string $message)
    {
        Cache::forget('catalog');

        return redirect()->route($route)->with('status', $message);
    }
}
