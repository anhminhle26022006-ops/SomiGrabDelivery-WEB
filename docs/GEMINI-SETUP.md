# Gemini runtime setup

The customer assistant calls Google's Gemini Interactions REST API from the PHP server. The API key must stay server-side; never add it to JavaScript, commit it, or paste it into chat.

## Local Windows PHP

Set `GEMINI_API_KEY` in the ignored repository-root `.env` file. The application loads this file through `app/Config/environment.php`. Keep `GEMINI_MODEL=gemini-3.8-flash` unless the selected AI Studio project does not have access to that model.

If PHP/cURL cannot verify Google's TLS certificate on Windows, set `GEMINI_CA_BUNDLE` to a readable CA bundle file. The application passes that path to cURL as `CURLOPT_CAINFO`.

## Container or hosted runtime

Add `GEMINI_API_KEY` as a secret environment variable in the hosting service. The repository `.env` is ignored by Git and is not uploaded by a branch push. Set `GEMINI_MODEL` only if you need a different model. The Docker image installs `ca-certificates` for HTTPS verification; leave `GEMINI_CA_BUNDLE` empty unless your host requires a custom bundle.

The chatbot returns an approved FAQ answer when the key is missing or Gemini cannot be reached. To verify the real provider connection and FAQ/safety behavior, run `php tests/gemini_live_semantic.php` in an environment that has outbound HTTPS access and a valid Gemini key. The report marks FAQ fallback responses as `BLOCKED` instead of counting them as live Gemini passes.
