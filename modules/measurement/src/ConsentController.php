<?php

namespace Narvi\Measurement;

use App\Http\Controllers\Controller;
use App\Measurement;
use App\Models\Page;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Modules\Purpose;

class ConsentController extends Controller
{
    public function edit(Measurement $measurement): Response
    {
        $consent = new Consent;

        return Inertia::render('modules/measurement/consent', [
            'version' => $consent->version,
            'languages' => array_map(fn (string $language): array => [
                'language' => $language,
                'words' => (object) ($consent->words[$language] ?? []),
                'defaults' => Consent::defaults($language),
            ], Site::current()->allLanguages()),
            'policyPage' => $consent->policyPage === null ? null : Page::query()->find($consent->policyPage)?->path,
            'tools' => array_map(fn (array $tool): array => [
                'name' => $tool['name'],
                'title' => $tool['title'],
                'purpose' => $tool['purpose']->value,
                'leaves' => $this->leavesNothing($tool['name']) ? [] : $tool['leaves'],
                'hosts' => $tool['hosts'],
                'signed' => isset($consent->exempt[$tool['name']]) ? [
                    ...Arr::only($consent->exempt[$tool['name']], ['by', 'at']),
                    'counts' => $consent->isExempt($tool['name'], $tool['settings']),
                ] : null,
            ], $measurement->tools()),
            'missingBlocks' => Consent::missingBlocks(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'version' => ['required', 'integer'],
            'policy_page' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255', Rule::exists('pages', 'path')->withoutTrashed()],
            'words' => ['required', 'array:'.implode(',', Site::current()->allLanguages())],
            'words.*' => ['array:'.implode(',', array_keys(Consent::WORDS))],
            // PostgreSQL refuses NUL characters and text that is not UTF-8, which does not match a pattern with /u.
            ...Arr::mapWithKeys(Consent::WORDS, fn (int $length, string $word): array => ["words.*.$word" => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', "max:$length"]]),
        ], [
            'policy_page.exists' => __('No page has this path.'),
            'words.*.*.max' => __('Write at most :max characters.'),
            'words.*.*.regex' => __('Write one line of text.'),
        ]);

        $version = Consent::save($values['words'], $values['policy_page'] ?? null, (int) $values['version']);

        // The form stays open: what it sends next is based on this change.
        Inertia::flash('version', $version);

        return $this->back($version === (int) $values['version'] ? __('Nothing changed.') : __('Saved. Every visitor is asked again.'));
    }

    public function sign(Request $request, Measurement $measurement, string $module, string $script): RedirectResponse
    {
        $request->validate(['stated' => ['accepted']], ['stated.accepted' => __('Confirm it before you sign.')]);
        $tool = array_find($measurement->tools(), fn (array $tool): bool => $tool['name'] === "$module/$script" && $tool['purpose'] === Purpose::Statistics) ?? abort(404);
        Consent::sign($tool['name'], $tool['settings'], $request->user() ?? abort(403));

        return $this->back(__('Signed. Visitors are not asked about :tool.', ['tool' => $tool['title']]));
    }

    public function withdraw(string $module, string $script): RedirectResponse
    {
        Consent::withdraw("$module/$script");

        return $this->back(__('Withdrawn. The tool waits for the consent of each visitor.'));
    }

    /**
     * What the owner reads before signing is about the settings of now.
     */
    private function leavesNothing(string $name): bool
    {
        $class = array_find(MeasurementServiceProvider::TOOLS, fn (string $tool): bool => "measurement/{$tool::name()}" === $name);

        return $class !== null && app($class)->leavesNothing();
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('measurement.consent.edit');
    }
}
