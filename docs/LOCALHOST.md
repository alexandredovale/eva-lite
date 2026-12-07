# Localhost testing - EVA Lite 1.1.0

## Open the application

With XAMPP Apache running and this project at its current location, open:

```text
http://localhost/eva.oceanno.com.br/eva-lite/
```

The direct entry point is `index.php`. Apache must enforce the supplied `.htaccess` rules. PHP's built-in server is suitable only for isolated loopback tests and does not protect `.env` or private paths through `.htaccess`.

The installation's real `.env` is preserved by this update and is not used by the automated checks. Configure it locally yourself if needed: a valid installation `APP_SECRET`, your supported DeepSeek model/key/endpoint, and optionally your OpenAI embedding key/model/endpoint. For localhost, `APP_ORIGIN` must be blank or exactly `http://localhost` (including a nondefault port if used). Do not include the application path in the origin. A blank/invalid application secret causes a safe 503 on API bootstrap.

Generate a new application secret only for a new/unconfigured installation:

```sh
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Never paste credentials into the chat or commit `.env`. Real provider calls made during your manual test may incur provider charges. Automated suites use fake configuration and do not call providers.

## Automated checks

```sh
php tests/run.php
php tests/http.php
```

The suites create isolated copies inside `work/` using empty provider keys and delete their own temporary fixture directories when finished. They do not read the installation's `.env` or change its runtime SQL/source index. The functional suite uses fake generation, review, and embedding transports to test memory recall; the HTTP suite checks browser-session lifecycle over loopback.

## Manual checklist

1. Open the widget and ask about the configured source. Version `1.1.0` is included in the `api.php` GET response.
2. State a temporary conversation preference, for example: "For this conversation, call my project Aurora." Continue for more than eight rounds, then ask what you called the project. The answer should use session memory while continuing to consult the source.
3. Reload the page in the same browser session. The complete conversation should be restored.
4. Open a private/incognito browser session. It must not know the first session's preference or show its history.
5. In the first session, select New conversation. The previous SQL interaction/query-vector rows should be deleted; the second browser session remains independent.
6. Explicitly end a conversation through `window.ChatboxIA.end()` from your browser's developer console. Reopen the widget; it starts empty. The ordinary close button only hides the panel.
7. For expiration cleanup, run `php private/cleanup-sessions.php`. To test actual timeout behavior, allow the normal idle or absolute lifetime to expire; the cleanup command deletes only expired conversations.

To exercise vector memory, configure OpenAI and ask several messages. Without that key, full session text remains available through lexical and chronological retrieval. A configured DeepSeek provider is still required for generated answers and semantic review; greetings alone do not prove provider integration.

For deployments or idle local installations requiring automatic cleanup without traffic, schedule the cleanup command every minute using the PHP executable and absolute project script path. No scheduled job is installed by this update. Exclude `work/` and `tests/` from hosting uploads and preserve the hosting account's own `.env` and runtime data.
