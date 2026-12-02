# Tuki language evaluation

At the scheduling baseline `ae2924b`, the local PHP 8.5.9 / PHPUnit 12.5.44 run on 3 December 2026 evaluated 21 labeled scheduling requests in English, Filipino and Taglish. All 21 passed, with 236 assertions. The [case-level record](tuki-language-2026-12-03.csv) contains only fictional utterances. Each timing in that CSV covers the PHPUnit case including fixture work.

Run from the repository root:

```sh
php vendor/bin/phpunit --filter 'test_unseen_wording_through_the_registrar_chat|test_paraphrased_card_request_preserves_untouched_fields' --log-junit tuki-evaluation.xml
```

The first suite exercises 12 translations of four scheduling situations. The second exercises nine previously investigated regression cases. The tests submit requests through Laravel, verify expected targets or clarification, and check the saved state. They use fictional accounts and no live provider calls. The observed agreement applies to these cases. The items are related across languages and the instructor examples informed development.

For request latency, the [earlier request-level record](../stage4/evidence/132-language-attempts.json) contains two sets of 12 requests. The arithmetic means of the recorded `ms` values are 15.82 ms and 18.94 ms. Deployment hardware and provider network latency would change the measurement.

The [human study packet](README.md) measures different outcomes. This evaluation supplies no SUS or quality questionnaire responses.
