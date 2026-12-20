<?php

namespace App\Http\Controllers\Api\Greenmail;

use App\Http\Controllers\Controller;
use App\Models\Greenmail\GreenmailContactGroup;
use App\Models\Greenmail\GreenmailSignupForm;
use App\Services\Greenmail\SignupForms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * A mailbox's sign-up forms: one per contact group, to put on its own
 * website. See docs/greenmail-signup-forms.md.
 */
class SignupFormController extends Controller
{
    public const MAX_FORMS = 20;

    public function __construct(private readonly SignupForms $forms) {}

    public function index(Request $request)
    {
        $owner = $this->owner($request);

        return response()->json([
            'forms' => GreenmailSignupForm::query()->where('owner_email', $owner)->with('group:id,name')->orderBy('title')->get()->map(fn ($form) => $this->present($form)),
        ]);
    }

    public function store(Request $request)
    {
        $owner = $this->owner($request);
        $data = $this->validated($request) + $request->validate([
            'group_id' => ['nullable', 'integer'],
            'group_name' => ['nullable', 'string', 'max:80', 'required_without:group_id'],
        ], ['group_name.required_without' => 'Choose a group, or name a new one, for the people who sign up.']);

        if (GreenmailSignupForm::query()->where('owner_email', $owner)->count() >= self::MAX_FORMS) {
            throw ValidationException::withMessages(['group_id' => 'You can have up to '.self::MAX_FORMS.' sign-up forms.']);
        }

        $group = ! empty($data['group_id'])
            ? GreenmailContactGroup::query()->where('owner_email', $owner)->findOrFail($data['group_id'])
            : GreenmailContactGroup::query()->firstOrCreate(['owner_email' => $owner, 'name' => trim($data['group_name'])]);

        if (GreenmailSignupForm::query()->where('group_id', $group->id)->exists()) {
            throw ValidationException::withMessages(['group_id' => "The group “{$group->name}” already has a sign-up form."]);
        }

        $form = GreenmailSignupForm::query()->create([
            'owner_email' => $owner,
            'group_id' => $group->id,
            'key' => GreenmailSignupForm::newKey(),
            'secret_encrypted' => Crypt::encryptString(GreenmailSignupForm::newSecret()),
            'title' => trim((string) ($data['title'] ?? '')) ?: $group->name,
            'redirect_url' => $data['redirect_url'] ?? null,
            'allowed_origins' => $data['allowed_origins'] ?? null,
            'server_only' => (bool) ($data['server_only'] ?? false),
        ]);

        return response()->json(['form' => $this->present($form->load('group:id,name'))], 201);
    }

    public function update(Request $request, GreenmailSignupForm $form)
    {
        abort_unless($form->owner_email === $this->owner($request), 404);
        $data = $this->validated($request);

        if (array_key_exists('title', $data) && trim((string) $data['title']) === '') {
            unset($data['title']);
        }

        $form->update($data);

        return response()->json(['form' => $this->present($form->load('group:id,name'))]);
    }

    /** Everyone who signed up through this form: subscribed, waiting to confirm, or unsubscribed (newest first). */
    public function subscribers(Request $request, GreenmailSignupForm $form)
    {
        abort_unless($form->owner_email === $this->owner($request), 404);
        $expired = now()->subDays(SignupForms::CONFIRM_DAYS);

        $subscribers = $form->signups()
            ->where(fn ($query) => $query->whereNotNull('confirmed_at')->orWhereNotNull('token_hash'))
            ->orderByDesc('confirmed_at')
            ->orderByDesc('requested_at')
            ->limit(10000)
            ->get()
            ->map(fn ($signup) => [
                'id' => $signup->id,
                'email' => $signup->email,
                'name' => $signup->name,
                'status' => match (true) {
                    $signup->unsubscribed_at !== null => 'unsubscribed',
                    $signup->confirmed_at !== null => 'subscribed',
                    $signup->requested_at?->lt($expired) ?? true => 'expired',
                    default => 'pending',
                },
                'requested_at' => $signup->requested_at?->toIso8601String(),
                'confirmed_at' => $signup->confirmed_at?->toIso8601String(),
                'unsubscribed_at' => $signup->unsubscribed_at?->toIso8601String(),
            ]);

        return response()->json(['subscribers' => $subscribers]);
    }

    /** A new secret: the old one stops working straight away. */
    public function rotateSecret(Request $request, GreenmailSignupForm $form)
    {
        abort_unless($form->owner_email === $this->owner($request), 404);
        $form->update(['secret_encrypted' => Crypt::encryptString(GreenmailSignupForm::newSecret())]);

        return response()->json(['form' => $this->present($form->load('group:id,name'))]);
    }

    /** The form stops working; the group and the people in it stay. */
    public function destroy(Request $request, GreenmailSignupForm $form)
    {
        abort_unless($form->owner_email === $this->owner($request), 404);
        $form->delete();

        return response()->json(['message' => 'Sign-up form deleted. The group and the people in it are still in your contacts.']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'redirect_url' => ['sometimes', 'nullable', 'url:http,https', 'max:500'],
            'allowed_origins' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'server_only' => ['sometimes', 'boolean'],
        ], ['redirect_url.url' => 'The thank-you page must be a full web address, starting with https://']);

        if (array_key_exists('allowed_origins', $data)) {
            $data['allowed_origins'] = $this->origins($data['allowed_origins']);
        }

        return $data;
    }

    /** "https://www.example.com/page, example.org" → "https://www.example.com https://example.org" */
    private function origins(?string $value): ?string
    {
        $origins = [];
        foreach (preg_split('/[\s,]+/', (string) $value) ?: [] as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $parts = parse_url(str_contains($entry, '://') ? $entry : 'https://'.$entry);
            if (! $parts || empty($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
                throw ValidationException::withMessages(['allowed_origins' => "“{$entry}” is not a website address."]);
            }
            $origins[] = strtolower($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));
        }

        return $origins ? implode(' ', array_values(array_unique($origins))) : null;
    }

    private function present(GreenmailSignupForm $form): array
    {
        return [
            'id' => $form->id,
            'key' => $form->key,
            'title' => $form->title,
            'group' => $form->group ? ['id' => $form->group->id, 'name' => $form->group->name] : null,
            'redirect_url' => $form->redirect_url,
            'allowed_origins' => $form->allowed_origins,
            'server_only' => $form->server_only,
            'secret' => $form->secret(),
            'subscribe_url' => $this->forms->url($form, 'subscribe'),
            'subscribed_count' => $form->signups()->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->count(),
            'pending_count' => $form->signups()->whereNull('confirmed_at')->whereNotNull('token_hash')->count(),
            'created_at' => $form->created_at?->toIso8601String(),
        ];
    }

    private function owner(Request $request): string
    {
        return $request->attributes->get('greenmail_session')->email;
    }
}
