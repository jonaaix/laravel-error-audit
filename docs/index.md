---
layout: home

hero:
  name: Laravel Error Audit
  text: Your errors, every morning.
  tagline: The last 24 hours of errors and warnings, in your inbox before you open the editor.
  image:
    src: /logo.svg
    alt: Laravel Error Audit
  actions:
    - theme: brand
      text: Get Started
      link: /getting-started
    - theme: alt
      text: View on GitHub
      link: https://github.com/jonaaix/laravel-error-audit
---

```bash
composer require aaix/laravel-error-audit
```

## What lands in your inbox

<a href="/laravel-error-audit/audit-mail.png" target="_blank" rel="noreferrer">
  <img src="/audit-mail.png" alt="The daily error audit email" width="240" style="float: right; width: 240px; margin: 0.25rem 0 1rem 1.5rem; border-radius: 10px; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);" />
</a>

**Two numbers.** How many errors and how many warnings were logged, and how many
different ones. The subject line carries both, so you know the answer from the
lock screen.

**One chart for both.** A spike at 03:00 tells a different story than an even
spread or a wall starting at 14:20. The shades in a bar tell
different issues apart. The chart is rendered to an image, so it shows in every
mail client.

**The issues right below.** Grouped by log channel, errors before warnings, the
most frequent first: how often it happened and when last, the error message, and
the first lines of your own code in the stack trace.

## What it costs

Nothing. The package reads your log files and calls no outside service.

## What the mail contains

Error messages can carry credentials and personal data. They are masked before
they enter the report, and that cannot be switched off. Details in
[Privacy](/privacy).
