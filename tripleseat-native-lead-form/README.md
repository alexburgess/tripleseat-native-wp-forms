# Tripleseat Native Lead Form (WordPress)

This plugin renders a native WordPress form and submits directly to the Tripleseat Lead API without using an iframe.

## 1) Install

1. Upload the `tripleseat-native-lead-form` folder to `wp-content/plugins/`.
2. Activate **Tripleseat Native Lead Form** in WordPress Admin.

## 2) Configure API and defaults

In WordPress Admin:

1. Go to `Settings` > `Tripleseat Leads`.
2. Add your `Public API Key`.
3. Optional: set `Default Success Message`.
4. Save changes.

The settings screen includes a **Shortcode Builder** that loads live dropdowns from your Tripleseat account:

- Location
- Lead Form
- Lead Source
- Referral Source

The builder also lets you:

- Select which referral sources appear in the form dropdown
- Build `location_routes` pairs by linking location + lead form (+ optional lead source)
- Save reusable shortcode bubbles (unique by WordPress `form_id`)

The endpoint is auto-built as:

`https://api.tripleseat.com/v1/leads/create.js?public_key=YOUR_PUBLIC_KEY`

## 3) Add shortcode to page

Basic usage (uses saved settings):

```text
[tripleseat_lead_form]
```

Useful options:

```text
[tripleseat_lead_form
  require_referral_source="true"
  show_location_selector="auto"
  location_label="Which winery location are you interested in?"
  form_id="winery-events"
]
```

## 4) Attribution capture

The plugin captures and sends these lead fields when present in URL params (or existing cookies):

- `campaign_source` (from `utm_source`)
- `campaign_medium` (from `utm_medium`)
- `campaign_name` (from `utm_campaign`)
- `campaign_term` (from `utm_term`)
- `campaign_content` (from `utm_content`)
- `gclid`

These values are stored in cookies for 30 days and included on submit.

## 5) Included form fields

- First name
- Last name
- Email address
- Phone number and extension
- Company
- Nature of this event
- Event date
- Start time
- End time
- Number of people
- Any additional information
- How did you hear about us (dropdown from selected Tripleseat referral sources)

## 6) Extra shortcode attributes

- `endpoint_url="https://api.tripleseat.com/v1/leads/create.js?public_key=..."` to bypass saved settings
- `lead_form_id="12345"`
- `location_id="67890"`
- `lead_source_id="12"`
- `referral_source_id="34"`
- `referral_options="10|Google\n11|Instagram\n99|Other|allow_other"`
- `location_routes="Napa|101|201|10\nSonoma|102|202|10"`
- `require_referral_source="true"`
- `show_location_selector="true|false|auto"`
- `validate_only="true"` to validate only (no lead created)
