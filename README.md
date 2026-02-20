# Tripleseat Forms (WordPress)

Native WordPress lead forms for Tripleseat without using an iframe.

## Disclaimer

This plugin is an independent project.  
It was **not created by, affiliated with, sponsored by, or endorsed by Tripleseat**.

## What this plugin does

- Sends leads to the Tripleseat Lead API (`/v1/leads/create.js`)
- Provides a full **Forms** builder in WordPress admin
- Pulls live account data from Tripleseat for:
  - locations
  - lead forms
  - lead sources
  - referral sources
- Supports:
  - single location + single lead form + single lead source mode
  - location routing pairs mode
- Lets you choose field visibility, required fields, and per-field icon display
- Saves reusable form configurations (unique by WordPress `form_id`)
- Shows where saved forms are currently used (pages/posts)
- Includes a **Styles** tab for editable form input CSS

## Installation

1. Upload `tripleseat-native-lead-form` to `wp-content/plugins/`.
2. Activate **Tripleseat Forms**.
3. Open **Tripleseat Forms** in the WordPress admin sidebar.

## Setup

### 1) API connection tab

Set:

- `Public API Key` (required)
- `Endpoint Base URL` (defaults to Tripleseat lead endpoint)

### 2) Forms tab

Use the Shortcode Builder to:

- choose targeting mode (single vs location routes)
- choose location/form/source
- choose referral dropdown options from live Tripleseat sources
- choose which form fields show, are required, and show icons
- set submit button text
- generate and save reusable shortcode configurations

### 3) Styles tab

Edit CSS applied to form inputs/selects/textareas using the WP code editor.

## Shortcode

Basic:

```text
[tripleseat_lead_form]
```

Example:

```text
[tripleseat_lead_form
  form_id="wedding-events-form"
  location_id="8019"
  lead_form_id="8818"
  lead_source_id="2"
  visible_fields="first_name,last_name,email_address,phone_number,event_description,event_date,start_time,end_time,guest_count,referral_source_id"
  required_fields="first_name,last_name,email_address,phone_number,event_description,event_date,start_time,end_time,guest_count"
  icon_fields="first_name,last_name,email_address,phone_number,event_date,start_time,end_time,guest_count,referral_source_id"
]
```

## Supported shortcode attributes

- `form_id`
- `endpoint_url`
- `lead_form_id`
- `location_id`
- `lead_source_id`
- `referral_source_id`
- `submit_label`
- `success_message`
- `visible_fields`
- `required_fields`
- `icon_fields`
- `referral_options`
- `location_routes`
- `show_location_selector` (`true`, `false`, `auto`)
- `location_label`
- `require_referral_source`
- `validate_only`

## Field/data behavior

- Email format is validated
- Phone formatting and basic phone validation is applied
- Optional extension toggle is supported
- Referral "Other" text can be conditionally shown
- UTM + gclid tracking values are captured and sent

Tracked fields:

- `campaign_source` (`utm_source`)
- `campaign_medium` (`utm_medium`)
- `campaign_name` (`utm_campaign`)
- `campaign_term` (`utm_term`)
- `campaign_content` (`utm_content`)
- `gclid`

Tracking cookies are stored for 30 days.
