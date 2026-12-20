<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Models\Speaker;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Display the registration view for someone invited by a member of an existing congregation.
     * The signed URL is reused as the form action, so the signature is checked again on submit.
     */
    public function createFromInvitation(Request $request, User $inviter): Response
    {
        return Inertia::render('Auth/Register', [
            'invitation' => [
                'inviterName' => $inviter->name,
                'congregation' => $inviter->congregation_id,
                'acceptUrl' => $request->fullUrl(),
            ],
        ]);
    }

    /**
     * Register a new congregation. Joining a congregation that already uses the system
     * requires an invitation, because the congregation name is what grants access to its data.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            ...$this->accountRules(),
            'congregation_id' => [
                'bail',
                'required',
                'string',
                'max:255',
                Rule::unique(User::class, 'congregation_id'),
                Rule::unique(Speaker::class, 'congregation_id'),
                Rule::unique(Schedule::class, 'congregation_id'),
            ],
        ], [
            'congregation_id.unique' => 'Esta congregação já usa o sistema. Peça a alguém dela um link de convite.',
        ], [
            'congregation_id' => 'congregação',
        ]);

        return $this->register($request, $request->string('congregation_id')->toString());
    }

    /**
     * Register someone into the inviter's congregation, ignoring any congregation sent in the form.
     *
     * @throws ValidationException
     */
    public function storeFromInvitation(Request $request, User $inviter): RedirectResponse
    {
        $request->validate($this->accountRules());

        return $this->register($request, $inviter->congregation_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function accountRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];
    }

    private function register(Request $request, ?string $congregationId): RedirectResponse
    {
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'congregation_id' => $congregationId,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
