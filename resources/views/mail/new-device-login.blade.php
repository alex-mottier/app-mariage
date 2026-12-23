{{-- Tâche 23c1 (S19) : e-mail de nouvelle connexion. Volontairement sans lien ni image distante. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ __('login_alert.title') }}</title>
</head>
<body style="font-family: Georgia, serif; color: #2b2b2b; line-height: 1.5; max-width: 560px; margin: 0 auto; padding: 24px;">
<h1 style="font-size: 20px; font-weight: normal;">{{ __('login_alert.title') }}</h1>
<p>{{ __('login_alert.intro') }}</p>
<ul>
<li>{{ __('login_alert.when', ['when' => $when]) }}</li>
<li>{{ __('login_alert.browser', ['browser' => $browser]) }}</li>
</ul>
<p>{{ __('login_alert.if_you') }}</p>
<p>{{ __('login_alert.if_not') }}</p>
<ol>
<li>{{ __('login_alert.step_password') }}</li>
<li>{{ __('login_alert.step_two_factor') }}</li>
</ol>
<p style="color: #6b6b6b; font-size: 14px;">{{ __('login_alert.no_link') }}</p>
</body>
</html>
