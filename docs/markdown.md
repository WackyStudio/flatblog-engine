# Markdown

Every `.md` file a `settings.yml` references (`file:` or `dir:`) is converted to HTML before templates see it. Markdown files anywhere else (`media/`, `images/`) are not converted.

## Rules

- **CommonMark is the default** (`league/commonmark` 2), with a compatibility layer that keeps the output of the old parser (ParsedownExtra 0.7) where sites rely on it. No `markdown:` key means CommonMark.
- `markdown: parsedown` in `config.yml` switches the whole site back to ParsedownExtra 0.7, byte-identical to sites built before this release. `markdown: commonmark` is the explicit default. Any other value stops the build: `config.yml: unknown markdown parser "…". Use "commonmark" or "parsedown".`
- The HTML has no trailing newline. Print it raw: `{!! $content !!}`.

### What CommonMark mode supports

- CommonMark core: headings, lists, quotes, code (fenced and indented), links, images, emphasis, hard breaks.
- Raw HTML passes through unchanged, and every link scheme is allowed (`javascript:`, `tel:`, …). Content is trusted.
- Markdown Extra features sites use: tables (alignment as `style="text-align: …;"`), footnotes (`[^1]`), attributes (`{.class #id}`), description lists, `~~strikethrough~~`.
- Parsedown compatibility:
  - bare `http://` and `https://` URLs become links (not e-mail addresses, not `www.` without a scheme);
  - quote blocks separated only by blank lines form one `<blockquote>`;
  - HTML entities stay as written (`&nbsp;` stays `&nbsp;`);
  - link and image destinations are kept as written, not percent-encoded;
  - emphasis Parsedown accepted, such as `** bold**`;
  - an HTML block right after a list or quote (no blank line) stays inside it;
  - code blocks end without a newline inside `<code>`, and runs of blank lines in them collapse to one.

### Not supported in CommonMark mode

| Markdown Extra feature | What happens | Do instead |
|---|---|---|
| Abbreviations `*[HTML]: Hyper Text` | printed as text | write `<abbr>` HTML, or `markdown: parsedown` |
| `markdown="1"` on an HTML block | the block's Markdown stays raw text | close the HTML, write Markdown, reopen; or `markdown: parsedown` |

Footnote bodies render as HTML. Parsedown escaped them (`&lt;p&gt;…`); that old bug is fixed in CommonMark mode and kept with `markdown: parsedown`.

## Examples

```markdown
| Plan  | Price |
|:------|------:|
| Basic |  10 € |

Read the docs at https://example.com/docs.[^1]

[^1]: Updated monthly.

## Prices {#prices .highlight}
```

```yaml
# config.yml: keep the pre-CommonMark output exactly (opt-out)
markdown: parsedown
```

## Gotchas

- Moving a site to this release changes Markdown HTML slightly (equivalent after normalisation for every known site). Compare `build/` before and after, or set `markdown: parsedown` first and switch later.
- In CommonMark mode `***x***` nests as `<em><strong>`, and `[a](/a?x=1&amp;y=2)` keeps a single `&amp;`. Parsedown differed; check pages that rely on the exact HTML.
- HTML blocks end at a blank line: Markdown after a blank line inside `<div>` is parsed, Markdown on the lines directly after `<div>` is not.
- Footnote numbers restart in every file; two footnotes in two files of one page can share an id.
