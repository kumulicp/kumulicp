{{-- A one-message page for links opened from emails, styled like the signed-out pages of the control panel --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ config('app.name') }}</title>
        <style>
            body { font-family: system-ui, sans-serif; display: flex; flex-direction: column; min-height: 100vh; align-items: center; justify-content: center; margin: 0; padding: 2rem 1rem; box-sizing: border-box; color: #262824; background: radial-gradient(circle at top, rgba(96, 66, 179, 0.1), transparent 60%), #f4f6f8; }
            .brand { margin-bottom: 1.5rem; font-weight: 700; font-size: 1.125rem; color: #6042b3; }
            main { box-sizing: border-box; width: 100%; max-width: 480px; padding: 2.5rem 2rem 2rem; border-radius: 1rem; background: #fff; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08); text-align: center; }
            .badge { display: flex; align-items: center; justify-content: center; width: 4rem; height: 4rem; margin: 0 auto 1.25rem; border-radius: 50%; }
            .badge svg { width: 2rem; height: 2rem; }
            .badge--success { color: #3d9209; background: rgba(61, 146, 9, 0.12); box-shadow: 0 0 0 8px rgba(61, 146, 9, 0.05); }
            .badge--danger { color: #e42222; background: rgba(228, 34, 34, 0.12); box-shadow: 0 0 0 8px rgba(228, 34, 34, 0.05); }
            p { margin: 0; font-size: 1.125rem; font-weight: 600; line-height: 1.5; }
            a.button { display: block; margin-top: 1.75rem; padding: 0.75rem 1.25rem; border-radius: 999px; background: #6042b3; color: #fff; font-weight: 600; text-decoration: none; }
            a.button:hover { background: #4f3596; }
        </style>
    </head>
    <body>
        <div class="brand">{{ config('app.name') }}</div>
        @yield('content')
    </body>
</html>
