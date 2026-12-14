<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\Support\Facades\Settings;
use Illuminate\Support\Str;

/**
 * The values a plan can ask an app to fill in for itself (docs/predefined-setting-values-plan.md): a plan holds one text
 * for every app on it, so a setting that depends on the app (its site address, the organization it belongs to) is
 * written with a token, `{url}`, and each app instance reads its own value for it.
 *
 * Only the tokens below are replaced. Any other braces in a value (JSON, a template meant for something else) pass
 * through as they are, and `{{url}}` is the way to write the text `{url}`. A token that has nothing to give for an
 * instance (no parent, no contact) is the empty text. Nothing secret is offered, as a plan's values are stored and
 * shown in plain text.
 */
final class PredefinedValues
{
    /** What a token is made of, between braces */
    private const NAME = '[a-z][a-z0-9_]*';

    /**
     * The tokens, in the order the picker lists them, with an example of what each gives (for the admin, who sees the
     * plan and not an instance).
     *
     * @return array<string, array{example: string, resolve: callable(AppInstance): ?string}>
     */
    private static function definitions(): array
    {
        return [
            'url' => ['example' => 'https://acme-site.example.org', 'resolve' => fn (AppInstance $i) => $i->address()],
            'domain' => ['example' => 'acme-site.example.org', 'resolve' => fn (AppInstance $i) => $i->domain()],
            'scheme' => ['example' => 'https', 'resolve' => fn (AppInstance $i) => Str::before($i->address(), '://')],
            'subdomain' => ['example' => 'acme-site', 'resolve' => fn (AppInstance $i) => Str::before((string) $i->domain(), '.')],
            'base_domain' => ['example' => 'example.org', 'resolve' => fn () => Settings::get('base_domain')],
            'admin_url' => ['example' => 'https://acme-site.example.org/wp-admin', 'resolve' => fn (AppInstance $i) => $i->admin_address()],
            'parent_url' => ['example' => 'https://hub.example.org', 'resolve' => fn (AppInstance $i) => $i->parent?->address()],
            'parent_domain' => ['example' => 'hub.example.org', 'resolve' => fn (AppInstance $i) => $i->parent?->domain()],
            'instance_name' => ['example' => 'wordpress-ab12c', 'resolve' => fn (AppInstance $i) => $i->name],
            'instance_label' => ['example' => 'Our website', 'resolve' => fn (AppInstance $i) => $i->label],
            'instance_id' => ['example' => '42', 'resolve' => fn (AppInstance $i) => (string) $i->id],
            'app_slug' => ['example' => 'wordpress', 'resolve' => fn (AppInstance $i) => $i->application?->slug],
            'app_name' => ['example' => 'WordPress', 'resolve' => fn (AppInstance $i) => $i->application?->name],
            'plan_name' => ['example' => 'Standard', 'resolve' => fn (AppInstance $i) => $i->plan?->name],
            'organization_name' => ['example' => 'Acme Church', 'resolve' => fn (AppInstance $i) => $i->organization?->name],
            'organization_slug' => ['example' => 'acme', 'resolve' => fn (AppInstance $i) => $i->organization?->slug],
            'organization_id' => ['example' => '7', 'resolve' => fn (AppInstance $i) => (string) $i->organization_id],
            'admin_email' => ['example' => 'admin@example.org', 'resolve' => fn (AppInstance $i) => $i->organization?->primary_contact?->email],
            'locale' => ['example' => 'en', 'resolve' => fn (AppInstance $i) => $i->organization?->default_locale],
            'mail_from' => ['example' => 'no-reply@example.org', 'resolve' => fn () => config('mail.from.address')],
            'mail_domain' => ['example' => 'example.org', 'resolve' => fn () => Str::after((string) config('mail.from.address'), '@')],
            'control_panel_url' => ['example' => 'https://panel.example.org', 'resolve' => fn () => config('app.url')],
        ];
    }

    /**
     * What the picker lists: each token with its label, what it is and an example, in the language of the page.
     *
     * @param  array<int, string>|null  $only  the tokens a setting allows, null for all of them
     * @return array<int, array{token: string, label: string, description: string, example: string}>
     */
    public static function all(?array $only = null): array
    {
        $tokens = [];

        foreach (self::definitions() as $token => $definition) {
            if ($only === null || in_array($token, $only, true)) {
                $tokens[] = [
                    'token' => $token,
                    'label' => __("admin.predefined_values.tokens.{$token}.label"),
                    'description' => __("admin.predefined_values.tokens.{$token}.description"),
                    'example' => $definition['example'],
                ];
            }
        }

        return $tokens;
    }

    public static function exists(string $token): bool
    {
        return array_key_exists($token, self::definitions());
    }

    /**
     * The text with its tokens replaced by what the instance has for them. A value that is not text is returned as it is.
     *
     * @param  array<int, string>|null  $only  the tokens a setting allows, null for all of them; another is left as written
     */
    public static function resolve(mixed $value, AppInstance $app_instance, ?array $only = null): mixed
    {
        return self::replace($value, $only, fn (array $definition) => (string) $definition['resolve']($app_instance));
    }

    /**
     * The text with each token replaced by its example, to show an admin what an app would get, and to check a value
     * against the rules of its setting before any app exists.
     *
     * @param  array<int, string>|null  $only
     */
    public static function example(mixed $value, ?array $only = null): mixed
    {
        return self::replace($value, $only, fn (array $definition) => $definition['example']);
    }

    /**
     * @param  array<int, string>|null  $only
     * @param  callable(array{example: string, resolve: callable}): string  $with
     */
    private static function replace(mixed $value, ?array $only, callable $with): mixed
    {
        if (! is_string($value) || ! str_contains($value, '{')) {
            return $value;
        }

        $definitions = self::definitions();
        $allowed = fn (string $token) => isset($definitions[$token]) && ($only === null || in_array($token, $only, true));
        $name = self::NAME;

        // `{{url}}` is the text `{url}`; the double braces of a name that is not a token are not touched
        return preg_replace_callback("/\{\{({$name})\}\}|\{({$name})\}/", function (array $match) use ($allowed, $definitions, $with) {
            if (($match[1] ?? '') !== '' && $allowed($match[1])) {
                return '{'.$match[1].'}';
            }

            if (($match[2] ?? '') !== '' && $allowed($match[2])) {
                return $with($definitions[$match[2]]);
            }

            return $match[0];
        }, $value);
    }

    /**
     * A token in the text that is written wrong, for the plan's form to refuse: one that is known but that the setting
     * does not allow, or one that is a typo of a token it allows (`{dmain}`, `{URL}`). Braces that are nothing like a
     * token are somebody else's text and are not a mistake.
     *
     * @param  array<int, string>|null  $only
     * @return array{token: string, suggestion: string|null}|null
     */
    public static function mistake(string $value, ?array $only = null): ?array
    {
        $allowed = array_values(array_filter(array_keys(self::definitions()), fn (string $token) => $only === null || in_array($token, $only, true)));

        // Single braces only: `{{url}}` is the way to write the text
        preg_match_all('/(?<!\{)\{([A-Za-z][A-Za-z0-9_]*)\}(?!\})/', $value, $found);

        foreach ($found[1] as $written) {
            $name = strtolower($written);

            if ($written === $name && in_array($name, $allowed, true)) {
                continue;
            }

            if ($written === $name && self::exists($name)) {
                return ['token' => $written, 'suggestion' => null];
            }

            $closest = null;
            $distance = strlen($name) <= 4 ? 1 : 2;

            foreach ($allowed as $token) {
                $apart = levenshtein($name, $token);

                if ($apart <= $distance) {
                    [$closest, $distance] = [$token, $apart];
                }
            }

            if ($closest !== null) {
                return ['token' => $written, 'suggestion' => $closest];
            }
        }

        return null;
    }

    /**
     * Whether the text has a token in it, one that would be filled in.
     *
     * @param  array<int, string>|null  $only
     */
    public static function hasTokens(mixed $value, ?array $only = null): bool
    {
        return is_string($value) && self::replace($value, $only, fn () => "\0") !== $value;
    }

    /**
     * Whether a setting may hold tokens: text, unless its definition turns them off (`'predefined' => false`). It may
     * also name the tokens it allows (`'predefined' => ['url', 'domain']`).
     *
     * @param  array<string, mixed>  $definition
     */
    public static function allowedFor(array $definition): bool
    {
        return in_array($definition['type'] ?? 'string', ['string', 'textarea'], true)
            && ($definition['predefined'] ?? true) !== false;
    }

    /**
     * The tokens a setting allows, null for all of them.
     *
     * @param  array<string, mixed>  $definition
     * @return array<int, string>|null
     */
    public static function onlyFor(array $definition): ?array
    {
        $predefined = $definition['predefined'] ?? true;

        return is_array($predefined) ? array_values(array_map('strval', $predefined)) : null;
    }
}
