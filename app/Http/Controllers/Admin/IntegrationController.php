<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations;
use App\Models\Integration;
use App\StoredText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Modules\ChecksSecrets;
use Narvi\Core\Modules\IntegrationAdapter;
use Narvi\Core\Modules\TestableIntegration;
use Throwable;

class IntegrationController extends Controller
{
    use Localizable;

    /**
     * Show the services that the modules can talk to, and how each one is doing.
     */
    public function index(Integrations $integrations): Response
    {
        return Inertia::render('admin/integrations', [
            'integrations' => array_map(fn (array $integration): array => [
                ...$integration,
                'group' => $integration['group']->title(),
                'error' => StoredText::inPanel($integration['error']),
            ], $integrations->all()),
        ]);
    }

    /**
     * Connect a service, or change how it is connected.
     */
    public function update(Request $request, string $module, string $name, Integrations $integrations): RedirectResponse
    {
        $adapter = $this->adapter($integrations, $module, $name);
        $connection = Integration::query()->firstOrNew(['name' => "$module/$name"]);
        // As it was sent: the middleware turns an empty text into null, and an empty object is not an empty list.
        $settings = json_decode($request->getContent())->settings ?? null;
        $isSame = fn (string $setting): bool => ($connection->settings->{$setting} ?? null) === (is_object($settings) ? $settings->{$setting} ?? null : null);
        // One that went to a host does not go to another.
        $lost = array_filter($adapter->secrets(), fn (array $about): bool => isset($about['for']) && ! $isSame($about['for']));
        $saved = array_diff_key($connection->savedSecrets(), $lost);
        $rules = ['secrets' => ['array'], 'confirmed' => $adapter->visitorData() === null ? [] : ['accepted']];

        foreach ($adapter->secrets() as $secret => $about) {
            // Left empty, the stored one is kept.
            $rules["secrets.$secret"] = [($about['required'] ?? true) && ! isset($saved[$secret]) ? 'required' : 'nullable', 'string', 'max:10000'];
        }

        $violations = $integrations->violations($adapter, $settings);
        $errors = validator($request->all(), $rules, [
            'secrets.*.required' => __('This field is required.'),
            'confirmed.accepted' => __('Confirm it before you save.'),
        ])->errors()->messages();

        $typed = array_filter(array_intersect_key($request->array('secrets'), $adapter->secrets()), filled(...));

        foreach ($violations as $violation) {
            $errors[ltrim($violation->path, '/')][] = StoredText::ofViolation($violation->message);
        }

        if ($errors === [] && $adapter instanceof ChecksSecrets) {
            foreach ($adapter->secretErrors($typed, $saved) as $secret => $message) {
                $errors["secrets.$secret"][] = $message;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($saved === []) {
            // Encrypted with another APP_KEY: Eloquent would compare them with the new ones, and fail.
            $connection->update(['secrets' => null]);
        }

        $connection->fill([
            'settings' => $settings,
            'secrets' => [...$saved, ...$typed],
            // With these secrets: what came before says nothing about new ones.
            'connected_at' => $typed === [] ? $connection->connected_at ?? now() : now(),
            // It was about the settings of before.
            'failed_at' => null,
            'error' => null,
            // The form showed it, and the person saved what they wanted of it.
            'proposal' => null,
            'proposed_at' => null,
        ])->save();

        return $this->back(__(':service is connected.', ['service' => $adapter->title()]));
    }

    /**
     * Forget the secrets and stop using a service. The settings stay, for whoever connects it again.
     */
    public function destroy(string $module, string $name, Integrations $integrations): RedirectResponse
    {
        $adapter = $this->adapter($integrations, $module, $name);
        Integration::query()->where('name', "$module/$name")->first()?->update([
            'secrets' => null, 'connected_at' => null, 'worked_at' => null, 'failed_at' => null, 'error' => null,
        ]);

        return $this->back(__(':service is not connected any more.', ['service' => $adapter->title()]));
    }

    public function refuse(string $module, string $name, Integrations $integrations): RedirectResponse
    {
        $this->adapter($integrations, $module, $name);
        Integration::query()->where('name', "$module/$name")->first()?->update(['proposal' => null, 'proposed_at' => null]);

        return $this->back(__('The proposed settings are gone.'));
    }

    /**
     * Ask the service, and show what was sent and what came back.
     */
    public function test(string $module, string $name, Integrations $integrations): RedirectResponse
    {
        $adapter = $this->adapter($integrations, $module, $name);
        $connection = Integration::connected("$module/$name");
        abort_unless($adapter instanceof TestableIntegration && $connection !== null, 404);

        try {
            // In English, because what went wrong is stored.
            $result = $this->withLocale('en', fn (): array => $adapter->sendTest($connection));
        } catch (Throwable $exception) {
            // Its message can hold an address with a secret in it, so only the log gets it.
            report($exception);
            $result = ['ok' => false, 'sent' => 'A test', 'received' => 'The service did not answer, or not in the way that was expected. The log of the application says more.'];
        }

        $result['ok'] ? $connection->worked() : $connection->failed($result['received']);
        Inertia::flash('tested', [
            'name' => $connection->name,
            'ok' => $result['ok'],
            'sent' => StoredText::inPanel($connection->plain($result['sent'])),
            'received' => StoredText::inPanel($connection->plain($result['received'])),
        ]);

        return redirect()->route('admin.integrations.index');
    }

    private function adapter(Integrations $integrations, string $module, string $name): IntegrationAdapter
    {
        return $integrations->adapter("$module/$name") ?? abort(404);
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('admin.integrations.index');
    }
}
