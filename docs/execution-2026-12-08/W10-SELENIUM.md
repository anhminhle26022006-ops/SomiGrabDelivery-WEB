# W10 — Selenium UI automation

Added `tests/selenium/chatbot_smoke.py`, which starts an ephemeral loopback server, renders the repository's real Customer assistant PHP template, serves the application assets, and mocks only the assistant API.

Result: 3/3 checks passed — blank input sends no request, a valid question is trimmed and sent once, and provider HTML is displayed as text. Desktop and mobile screenshots plus the JSON result are in `evidence/selenium/`.

Scope: chatbot UI only, local fixture identity, no Gemini call, no application database write. Voucher and Rating UI regression is still exercised by the existing Playwright tests; a full Selenium suite across all roles is not claimed.
