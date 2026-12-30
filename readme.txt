=== Myndaris No-AI Chatbot ===
Contributors: myndaris
Tags: chatbot, chat, faq, customer support, decision tree
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Rule-based chatbot with clickable answer buttons. Build branching flows visually or as JSON. No AI, no external requests, no personal data.

== Description ==

**Myndaris No-AI Chatbot** adds a friendly chat assistant to your WordPress site that guides visitors with **clickable answer buttons** instead of free text. There is no AI and no third-party service: you design a branching conversation (a decision tree) and your visitors click their way to the right answer, page or contact option.

Use it to answer frequently asked questions, qualify leads, route visitors to the right department, help them choose a product, service or language, or send them to your contact page, booking form, phone or email. It works 24/7 and always gives the answers you wrote.

= What makes it different =

* No AI and no third-party service: the visitor only sees the answers you wrote, and the whole conversation runs in the browser without any request to your server or to anyone else.
* Two editors kept in sync: a visual flow builder for everyone and a JSON code editor with export, import and built-in schema documentation you can hand to any AI assistant to draft a flow for you.
* Every flow is validated on the server: broken references, unsafe links and invalid items are discarded and reported, so a bad import never breaks your site. If the JSON is not usable, the flow you had is kept.
* Stays out of the way: if your theme or another plugin already has a bar or a button in the same bottom corner, such as a search button, the bottom bar of a shop on phones or another chat button, the launcher moves up by itself and sits above it.
* Small and cache friendly: one vanilla JavaScript file and one CSS file (about 33 KB in total before compression), no jQuery on the frontend, no admin-ajax calls, so it works with full-page caching.
* Spanish (es_ES) translation included: on a Spanish site, the default texts and the sample flow are created in Spanish.

= Features =

* Option-based (rule-based) chatbot with no AI: every step shows a message, answer buttons that lead to other steps and an optional final link (call to action).
* Branching flows with hundreds of steps: several paths, several endings and buttons that go back to the main menu.
* Visual flow builder: add steps, write the messages, connect each answer button to another step and choose the start step, without writing code.
* JSON code editor kept in sync with the builder, plus export and import of the flow as a .json file.
* Built-in schema documentation ready to paste into the AI assistant of your choice, so it can write or extend your flow for you. Paste the result back and the plugin validates it.
* Floating launcher with "Back" and "Restart" buttons inside the conversation.
* Four corner positions, plus horizontal and vertical offsets.
* Design options: colors, corner radius, font size, panel size and launcher size.
* Consistent look: the widget is protected from the button and link styles of the theme.
* Works on any screen: on phones the open chat uses the whole height, and the launcher never ends up outside the window.
* Final links accept https, mailto, tel and relative URLs. External links open in a new tab.
* Accessible: real buttons, ARIA attributes, keyboard support (Esc closes the panel), visible focus and reduced motion support.
* Lightweight: vanilla JavaScript (no jQuery on the frontend) and assets loaded only when the chatbot is shown.
* Translation ready, with the Spanish (es_ES) translation included.

= Secure by design =

* No frontend endpoints: the widget does not use admin-ajax or the REST API, the conversation runs in the browser.
* Settings are saved through the Settings API, with a nonce, the manage_options capability and strict sanitization.
* Strict validation of the flow JSON: size and depth limits, allowlists, maximum lengths, references that must exist and links limited to http, https, mailto, tel and relative URLs.
* No HTML in the flow: every text is displayed as plain text, never as HTML.

= Privacy =

Myndaris No-AI Chatbot does not collect, store or send any personal data, sets no cookies and makes no external requests. It only remembers, in the browser's session storage, whether the chat window is open. A suggested text is added to the WordPress privacy policy guide.

= Optional credit link =

A small "powered by myndaris.com" link can be shown next to the chat launcher. It is **off by default** and only appears if you enable it in the "Support Myndaris" box of the settings page. The plugin works exactly the same with or without it.

== Installation ==

1. Install the plugin from the Plugins screen of your site, or upload the `myndaris-no-ai-chatbot` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen.
3. Go to Chatbot in the admin menu. A sample flow is already loaded so you can see how it works.
4. Edit the conversation in the Flow builder tab, or paste a JSON flow in the Code tab.
5. Adjust the position, colors and texts, then click Save Changes.

== Frequently Asked Questions ==

= Does it use artificial intelligence? =

No. It is a rule-based chatbot: visitors only click the buttons of the conversation tree that you define, so the answers are always the ones you wrote.

= Does it send data to external servers? =

No. There are no external requests and the plugin adds no endpoints to the frontend. The flow is delivered with the page, already sanitized, and the whole conversation happens in the visitor's browser.

= Can I create the flow with an AI? =

Yes. The Code tab includes the schema documentation ready to copy. Paste it into your favorite AI assistant, describe the conversation you want and import or paste the JSON it returns. The plugin validates it and discards anything invalid without breaking your site.

= What if my website already has a floating button or a bottom bar? =

At the bottom of the screen, the launcher sits above it. It checks its corner when the page loads, a few seconds later and when the visitor clicks or stops scrolling, because some buttons and notices take a while to appear and others go away. Tall panels, such as a large cookie notice or an open chat, do not count. On short screens, such as a phone held sideways, there may be no room for every button: then it stays in the place you chose.

If you prefer another place, choose the corner and adjust the horizontal and vertical offsets (in pixels) in the General tab.

= Can a step link to a page, an email address or a phone number? =

Yes. Any step can end with a link button. Use a full URL (https://...), a relative URL (/contact/), mailto: or tel:. Links to other websites open in a new tab.

= Can I change the design with my own CSS? =

The Appearance tab covers colors, corners and sizes. For anything else, use the CSS editor that WordPress already has (Additional CSS, in the Site Editor or in the Customizer) and start your rules with `#mcb-root`, for example `#mcb-root .mcb-launcher`.

= Can I hide the chatbot on some pages? =

Yes, with the `myndaris_chatbot_display` filter. For example, to hide it on a page with the slug "checkout": `add_filter( 'myndaris_chatbot_display', function ( $display ) { return is_page( 'checkout' ) ? false : $display; } );`

= Is it translated? =

The plugin is translation ready and includes a Spanish (es_ES) translation. The default texts and the sample flow are created in your site language when you activate the plugin.

= What happens when I delete the plugin? =

Its settings and the flow are removed from the database (on multisite, from every site of the network).

== Screenshots ==

1. A visitor chooses answers and gets a recommendation, with a link at the end of the conversation.
2. The visual flow builder: each step has a message, its answer buttons and an optional final link.
3. The chat on a phone, where the open panel uses the whole height of the screen.
4. The Appearance tab, with the colors of the header, the bubbles, the answer buttons and the launcher.

== External services ==

This plugin does not connect to any external service and does not load third-party resources. The only external address it can print is the optional credit link to https://myndaris.com/, which is off by default: it is a plain link, so no data is sent unless a visitor clicks it. The links you add to your own flow point wherever you decide.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
