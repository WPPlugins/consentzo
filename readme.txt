=== Consentzo, by Deskzo ===
Contributors: deskzo
Tags: cookie consent, crm, contact form, leads, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your Consentzo cookie banner, trackers held until visitors agree, and enquiries from the supported forms you switch on, sent to Deskzo as leads.

== Description ==

Consentzo joins two things most websites keep apart: what a visitor agreed to, and the enquiry they sent.

It connects your website to a service, so it needs a [Deskzo workspace](https://deskzo.com), which is free for 14 days and paid after that. The banner needs [Consentzo](https://deskzo.com/consentzo) in it; the leads don't. Until you connect it, the plugin sends nothing anywhere, and no form sends leads until you switch that form on.

Consentzo and Deskzo are both made by Deskzo Software Private Limited, which also makes this plugin.

= Cookie banner =

* Shows the banner you designed in Consentzo, in the languages you chose.
* Holds back known trackers (Google Analytics, Tag Manager, Google Ads, Meta Pixel, LinkedIn, Microsoft Clarity and Advertising, Hotjar, TikTok, X, HubSpot and more) until the visitor agrees to their purpose, including those another script adds later.
* YouTube, Vimeo and Google Maps embeds wait too, with a button to show just that one.
* Tag Manager waits for marketing, because it can load anything. You can change what any tracker waits for.
* Google consent mode v2: hold Google's tags back completely, or let them load in consent mode.
* When a visitor withdraws, the cookies those trackers left on your website are deleted.
* Passes each choice on through the WP Consent API, if you have that plugin.
* Shortcodes for your footer: `[consentzo_choices]`, `[consentzo_notice]` and `[consentzo_rights]`.

= Leads in Deskzo =

* Works with Contact Form 7, WPForms, Fluent Forms, Ninja Forms, Formidable Forms and Forminator, and with the forms of Elementor Pro, Gravity Forms, Bricks and Divi. See "What has been tested" below.
* Matches each form's fields to Deskzo by itself, including your own custom fields. You can change any of it. An answer with no place of its own goes into the lead's message, so nothing is lost.
* Remembers which advert or website a visitor first came from, across pages, when they agree to analytics or marketing cookies.
* Writes down what they agreed to on the form, in its own words, with the time and page.
* If Deskzo can't be reached, the enquiry waits on your website and is tried again for two days. Sending twice never makes two leads.
* Emails you when enquiries aren't arriving, and when a form that is usually busy goes quiet.
* Sends enquiries from the last 90 days that came before you connected, from the form plugins that keep them.
* A WhatsApp button that asks for a name and number first, so you have the lead even if they never write.

= WooCommerce =

* Asks for consent at checkout, on the classic checkout and the block one, in the words and languages you wrote in Consentzo.
* The boxes are never ticked beforehand, and nobody has to tick one to buy.
* Each yes goes into your consent record with the version of the words the customer saw, and is shown on the order. A box left alone records nothing.
* Sends paid and cash on delivery orders to Deskzo as leads, with the items, the total and the campaign, if you switch that on.
* Sends orders that weren't paid for within an hour too, if you switch that on, so somebody can call.

= What has been tested =

WooCommerce was tested with version 11.4 on WordPress 7.1, on both checkouts. The block checkout needs WooCommerce 8.9 or later. An express button that skips the checkout page also skips the boxes, and then nothing is recorded.


Tested with Contact Form 7 on WordPress 7.2, and on WordPress 7.1 with WPForms Lite, Fluent Forms, Ninja Forms, Formidable Forms and Forminator. Gravity Forms, Bricks and Divi are paid, and are connected from their documentation: send yourself a test enquiry before relying on them.

Elementor Pro was tested with a stand-in, not with Elementor Pro itself: both its Form widget and the Atomic form of Elementor 4. Send yourself a test enquiry from each before relying on it. An Atomic form's enquiry is sent when Elementor has shown the visitor its success message.

Uploaded files aren't sent to Deskzo. They stay in your form plugin.

== Installation ==

1. In WordPress, open Plugins, Add New, search for Consentzo, install it and activate it. If you have the zip instead, choose Upload Plugin there.
2. For leads: in Deskzo, open Settings, Lead capture API, name a key after this website and create it. Copy the connection code, which is shown once. In WordPress, open Consentzo, Leads, paste it and press Connect.
3. Open Consentzo, Forms, and switch on each form whose enquiries are leads. "Match fields" shows where each answer goes, and sends a test.
4. For the banner: in Deskzo, open Consentzo, your website, Banner, and copy its tag. In WordPress, open Consentzo, Cookie banner, paste it and save.
5. For WooCommerce: in Deskzo, open Settings, Developers & API, and make a key that may read and write consents. In WordPress, open Consentzo, Shop, paste it, choose what to ask and save. Orders are switched on there too.

If you use a page cache, clear it after changing the banner. The plugin asks WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Optimizer and Autoptimize to do so by itself.

== Frequently Asked Questions ==

= Does this make my website comply with the DPDP Act or the GDPR? =

No plugin can promise that. It gives you the banner, the record and the waiting trackers. What you say in your notice and do with people's data is yours.

= Why did my analytics numbers fall? =

Visitors who don't agree are no longer counted. That is what consent means. Google's consent mode gives Google a modelled estimate instead, under Consentzo, Cookie banner, Trackers.

= A script isn't held back =

Add its address under Consentzo, Cookie banner, Trackers, with the purpose it waits for. Iframes that a script writes into the page as text, rather than creating, can start before they are noticed.

= Is anything kept on my website? =

An enquiry waits here, encrypted, until Deskzo has it. After that only the form's name, the time and the lead's number stay, for 30 days. WordPress's own tools to export and erase personal data include what is waiting.

= Do I keep my form plugin's own emails and entries? =

Yes. Nothing about the form changes.

= I had the earlier Consentzo plugin, with only the banner =

Upload this one and choose "Replace current with uploaded". Your banner and its settings carry over. They are now under Consentzo in WordPress's menu, not under Settings.

= Where do I get help? =

Ask in this plugin's support forum, or [write to us](https://deskzo.com/contact).

== Screenshots ==

1. The cookie banner, and what each tracker waits for.
2. Which forms send their enquiries to Deskzo, and the WhatsApp button.
3. Matching a form's fields to Deskzo. It fills this in by itself.
4. What was sent, and what came of it.

== External services ==

This plugin talks to these, and to nothing else. None is used until you connect it or switch it on:

* Your own Deskzo workspace, at the address in your connection code. It is asked whether the key works when you connect or check it. It is sent each enquiry from the forms you switch on, when a visitor sends one: what they wrote, the page's address, the campaign it came from and what they agreed to. If you choose to send past enquiries, it is sent those too. With WooCommerce, once you connect an API key, it is asked for the words of your consent boxes about once an hour, and sent what each customer ticks with their email address and phone number; and it is sent the orders you switch on. [Terms](https://deskzo.com/terms), [privacy](https://deskzo.com/privacy).
* Consentzo, at the address in your banner's tag. Once you save the tag, visitors' browsers load the banner from it on every page, and it records each cookie choice with the time and a random number for that browser. Your website asks it whether the tag is right when you save or check it. The notice and rights links open pages on it. It is part of Deskzo: [terms](https://deskzo.com/terms), [privacy](https://deskzo.com/privacy).
* WhatsApp (wa.me), only when you switch the WhatsApp button on and a visitor presses it. [Terms](https://www.whatsapp.com/legal/terms-of-service), [privacy](https://www.whatsapp.com/legal/privacy-policy).

== Upgrade Notice ==

= 1.1.0 =
Your banner and its settings carry over. They move from Settings to Consentzo in the menu.

== Changelog ==

= 1.3.1 =
* What visitors and administrators send is cleaned as soon as it is read, and an address is checked before it is kept.
* Says more plainly that only the forms you switch on send leads.

= 1.3.0 =
* WooCommerce: consent boxes at checkout, each yes kept in your consent record, and orders sent to Deskzo.

= 1.2.1 =
* Tested on WordPress 7.2.
* Says more plainly which services the plugin talks to, and when.

= 1.2.0 =
* Elementor 4's Atomic form is listed and sent too, beside the Form widget.

= 1.1.0 =
* Forms' enquiries become leads in Deskzo, with where they came from and what was agreed to.
* Trackers pasted into a theme, added later by another script, and video and map embeds now wait too.
* Alerts, past enquiries and a WhatsApp button.

= 1.0.0 =
* The cookie banner.
