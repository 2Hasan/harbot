<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Design\BotMark;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Users\CreateOwner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The first-run installer (§11): the interface language, the default time zone for new bots, and the owner account.
 * It is open only until the owner account exists. After that it leads to the panel.
 */
final class InstallController extends Controller
{
    public function __construct(private readonly GeneralSettings $general) {}

    public function show(): View|RedirectResponse
    {
        if (User::query()->exists()) {
            return $this->toPanel();
        }

        return view('install', [
            'mark' => BotMark::svg(0),
            'locales' => GeneralSettings::LOCALES,
            'defaultLocale' => $this->general->locale(),
            'timeZones' => timezone_identifiers_list(),
            'defaultTimeZone' => config()->string('telegram.default_time_zone', 'Asia/Bahrain'),
        ]);
    }

    public function store(Request $request, CreateOwner $owners): RedirectResponse
    {
        if (User::query()->exists()) {
            return $this->toPanel();
        }

        $data = $request->validate([
            'locale' => ['required', Rule::in(GeneralSettings::LOCALES)],
            'time_zone' => ['required', Rule::in(timezone_identifiers_list())],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:'.CreateOwner::MIN_PASSWORD_LENGTH, 'confirmed'],
        ]);

        $locale = (string) $data['locale'];
        $timeZone = (string) $data['time_zone'];
        $name = (string) $data['name'];
        $email = (string) $data['email'];
        $password = (string) $data['password'];

        // Two installs at once would both see no owner. The lock makes the second one wait, then find the owner.
        $response = Cache::lock('harbot:install', 10)->block(5, function () use ($locale, $timeZone, $name, $email, $password, $owners): RedirectResponse {
            if (User::query()->exists()) {
                return $this->toPanel();
            }

            DB::transaction(function () use ($locale, $timeZone, $name, $email, $password, $owners): void {
                $owners->handle($name, $email, $password);
                $this->general->setLocale($locale);
                $this->general->setDefaultTimeZone($timeZone);
            });

            return $this->toPanel();
        });

        assert($response instanceof RedirectResponse);

        return $response;
    }

    private function toPanel(): RedirectResponse
    {
        return redirect()->to('/'.config()->string('panel.path'));
    }
}
