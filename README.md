# Formcentric Connect

Integrates Formcentric Cloud forms into TYPO3 13 and 14 LTS. Editors pick a form in a content element,
the frontend embeds it via the Formcentric script, and the form can be opened in the Formcentric
editor on https://editor.formcentric.com directly from TYPO3.

## Features

- Content element *Formcentric Form* with a selector: search, folder, state and sort filters,
  detail card with state, language, dates, editor and embed ID.
- *Edit in Formcentric* opens the form in the Formcentric editor.
- Page module preview with form name and publication state.
- Frontend embed through the Formcentric script, registered once per page.
- Credentials per site through site settings, or globally through the extension configuration.
- English and German backend texts.

## Requirements

- TYPO3 13.4 LTS or 14 LTS
- PHP 8.2 or later with the `intl` extension
- Fluid Styled Content
- A Formcentric Cloud tenant with API credentials

## Installation

```
composer require formcentric/connect-typo3
```

Then:

1. Add the site set **Formcentric Connect** to your site (*Site Management → Sites*, tab *Sets*).
   If your project configures TypoScript through `sys_template` records with the *Clear* flags set,
   include the static template *Formcentric Connect* in your root template instead.
2. Enter the API client ID and secret under *Site Management → Settings*, category
   *Formcentric Connect*, or under *Admin Tools → Settings → Extension Configuration*.
3. Register your website domain as allowed domain in Formcentric Cloud.
4. Allow the content element in your backend layouts.

## Configuration

| Site setting                       | Extension configuration | Description                                                                              |
|------------------------------------|-------------------------|------------------------------------------------------------------------------------------|
| `formcentric.connect.clientId`     | `clientId`              | API client ID. The environment (`formcentric.dev` / `.show` / `.com`) is derived from it. |
| `formcentric.connect.clientSecret` | `clientSecret`          | API client secret.                                                                       |
| `formcentric.connect.host`         | `host`                  | Optional host override.                                                                  |

Site settings take precedence over the extension configuration. Outbound requests use the global
TYPO3 HTTP settings including `[HTTP][proxy]`. Sites that enforce a frontend Content Security Policy
get the allowances for the Formcentric hosts from the extension.

## Usage

Add *Formcentric Form* to a page, pick a form in the selector and save. The selector lists one row
per embed: a form with several embeds in Formcentric (one per design) appears once per embed,
titled with the embed's label; the design is shown in the details of the selected form. Published
forms are rendered in the frontend with the selected embed; an embed that was deleted in Formcentric
falls back to the form's default embed, a form that was deleted is no longer rendered. Unpublished
forms, deleted forms and forms for which Formcentric provides no embed ID show a notice to logged-in
backend users and nothing to visitors. The selector does not offer forms without embed ID.

## Troubleshooting

- **"Formcentric Connect is not configured for this site"**: no credentials found for the site.
- **"Formcentric Cloud could not be reached"**: the API returned an error, the detail line names
  the cause. It is also logged as a warning.
- **The frontend shows "Ups?!"**: the website domain is not registered as allowed domain in
  Formcentric Cloud.

## Support

https://www.formcentric.com

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
