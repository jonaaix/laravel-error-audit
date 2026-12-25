# Privacy

The package calls no outside service. What it reads leaves your application only
in the mail it sends — but error messages can carry credentials and personal
data, and a mail is easily forwarded. This page is what the mail contains, and
what protects it.

## Redaction

**Always on, cannot be disabled.** Masked before a message enters the report:

- Emails, `Authorization` headers, API keys and tokens
- Database DSNs, session and cookie values, JWTs
- Cloud credentials, private keys, card numbers, IBANs
- Any long high-entropy string — credential formats no list anticipates

Two more guarantees: a message more than half masked is **hidden** rather than
shown half-redacted, and stack frames keep only file, line and `Class::method` —
argument values never survive parsing.

Masking works by pattern. A name or a street address in a message is not
recognised, so send the report only to people who may read your logs.

## What the mail contains

```php
'redaction' => [
    'context_level' => 'full',
    // 'class_only' | 'message_only' | 'full'
],
```

| Value | Shown |
|---|---|
| `class_only` | exception class, level, channel, counts |
| `message_only` | adds the masked message |
| `full` | adds the first three application frames of the stack trace |

An entry logged without an exception has no class. With `class_only` it is named
after its message with every value replaced by a placeholder.

## Custom patterns

```php
'redaction' => [
    'extra_patterns' => [
        '/\bCUST-\d+\b/' => '{customer}',
    ],
],
```
