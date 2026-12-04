# Trail Equipment Listing

Equipment listing using the Trail API.

## What the page shows

The page lists all items that the Trail API token can see.

- **Available for loan:** items whose Trail "Reservable" setting is Yes.
  For these, the page shows:
  - how many are free right now
  - when the next one is due back
  - when the next future reservation starts
  - a "Request a loan" link that opens a pre-filled email
- **For use on the premises only:** all other items, without loan availability.

The equipment is grouped by location. Items of the same model in the same
location are shown as one entry with a total quantity. Items that are
inside another item (kit parts) are not shown.

## Structure

| Path | Contents |
|---|---|
| `public/index.php` | The page: UI texts, layout and output |
| `public/styles.css` | Base styles |
| `public/equipment.css` | Styles of this page |
| `src/trail.php` | Trail API calls and availability logic |
| `config/config.example.php` | Template for the configuration |

## Setup

1. Copy `config/config.example.php` to `config/config.php`.
2. Fill in your values, see [Configuration](#configuration). The API token
   decides which items are listed. `config.php` is in `.gitignore`, so
   never commit it.
3. Optional: put the logo files in `public/` and name them in `$site['logo']`.
   Files named `logo*` are in `.gitignore`, so each site keeps its own.
4. Point the web server's document root to `public/`.

Requires PHP 8 with the curl and mbstring extensions.

## Configuration

`config/config.php` sets three variables:

| Variable | Contents |
|---|---|
| `$code` | Trail API token (Basic auth) |
| `$trail_items_baseurl` | Items endpoint, such as `https://example.trail.fi/api/v1/items` |
| `$site` | Site-specific texts and contact details, see below |

Keys of `$site`. A text can be one string or a list by language (`fi`, `sv`, `en`).

| Key | Contents | If not set |
|---|---|---|
| `title` | Page title | A general title, such as "Equipment" |
| `help_email` | Address that gets the loan requests, also shown in the footer | No loan links |
| `loan_subject` | Subject of the loan request email | Empty subject |
| `logo` | Logo file in `public/` and alt text per language | No logo |
| `help_portal` | Helpdesk portal URL in the footer | Line not shown |
| `phone` | Helpdesk phone number in the footer | Line not shown |
| `phone_hours` | Opening hours shown after the phone number | Not shown |

`title` and `help_email` are recommended. If they are missing, a warning is
written to the PHP error log. A logo whose file is not found is not shown,
and a warning is logged. Without any contacts there is no footer.
Only a missing `$code` or `$trail_items_baseurl` stops the page.

## Notes

- API documentation: https://api-doc.trail.fi
