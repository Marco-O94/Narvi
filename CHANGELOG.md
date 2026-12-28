# Changelog

What changes for a site, by release. The form is that of [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), with each entry
on one line and without markup, because a site shows them as plain text. The top entry carries the version of `App\Narvi`.

## [0.5.0] - 2026-12-28

### Added

- With the module Articles, one template of the site goes around every article that uses it: title, author, days, picture and sources. Change it once, under Articles, Template, or with an AI agent, and all of them change. A site that never changes it has a ready one, in English or Italian.
- Each article chooses under Layout, in its fields, between the template of the site and a layout of its own. A new article uses the template, and the page holds only the text. The articles that were there before stay as they are.
- Two new blocks of that module show the title and the picture of the page: Article title and Article picture.

### Security

- A library of Narvi, CommonMark, is updated because of a security advisory. Narvi does not use the part it is about.

## [0.4.0] - 2026-12-27

### Added

- A phone downloads the first photo of a page once, and no longer a smaller copy before the sharp one, when a markup block draws it in a frame as tall as its style says, such as the whole window.
- The fallback of a block with code can say where the blocks inside it go, so visitors and search engines get them also before the approval, without JavaScript and after an error, and the builder shows them there.
- The builder shows a page as visitors see it: it runs the blocks with code that an administrator approved and that visitors get, draws their windows open to be written in, and shows a tablet and a phone at their own width also for blocks whose style asks for the width of the window.
- A new skill for AI agents, narvi-import-page: how to rebuild on a site a page that exists already, such as a mockup, so that it looks the same. It compares the two at three widths, has a whole example, and says what is still different.
- Before an administrator approves a block, its preview is as wide as on the page and has the colours of that page, also for a block with buttons. The builder shows the blocks inside one with code, to write in them, and the Page tab lists all that a page has of its own.
- A menu can be drawn in a markup block, at any width and with any look. A markup block shows only images of the site.
- The theme can have the page colour and the text colour of a design, and an image of the library that repeats behind the pages. A page without the header and the footer can have a theme of its own. A change of the theme of the site, also by going back to an old version, names the pages whose own colours no longer go with it.
- A blank page lets the blocks that draw a design go from edge to edge, with no width, space or veil to turn off. It is also a choice of every section.
- A window can be bare, for blocks that draw all of it, the pause button and the menu on a phone can be round icons, and a carousel can go round, show a whole slide on a phone and leave its arrows to the page.
- One press can do more than one thing, such as close a window and open another. The menu on a phone closes with a press elsewhere, and the classes of a block with code reach the windows that it opens.
- Images are sharper: one that is shown at its own width is no longer compressed twice, unless its file is much heavier than a copy, and large photos also get a copy 2560 pixels wide. Run php artisan narvi:media:variants for those that are there already.
- The doctor, the dashboard and the theme say when the site does not serve the fonts of its theme.
- A markup block can do more of what a design asks: parts that are pressed and open a window or act on another block, titles that unfold, several places for blocks, a picture of the library as a pattern or a mask, photos that melt into the page, a bar that stays at the top, and a movement that follows the scroll. In the builder, Place in the settings of a block says where it goes in the one around it.
- A link to a part of a page glides there when it is pressed instead of jumping, unless the visitor asked for less movement or stopped it, and a part of a markup block can have a name for such links.
- A photo that a markup block crops is sharp also in a tall and narrow frame, and the picture that a page loads first is no longer a pattern in the background.
- A site can have blocks of a new kind, markup: a drawing or a layout in HTML, SVG and CSS that no other block has. Their texts, links and images are settings like those of any block, so people edit them in the builder and agents translate them. They hold no script, their style changes nothing around them or in the blocks inside them, and their movement stops with that of the page.
- Visitors see a markup block that came in on a running site only after an administrator approves it, under Blocks, with the password. There they see it in a frame of its own, read its markup and its style, and see who sent it and when. The approval is for exactly that content: a block that is replaced waits again, and one can also be refused. A page that uses one can be published before, and shows nothing in its place. The menu and the dashboard say how many wait.
- AI agents can send markup blocks where an administrator allows it, with Agents may send markup blocks under Site, Identity. It is off, and no agent can turn it on or approve a block.
- A site can have blocks with code that came in while it was running, for behaviour or a drawing over time that no other block has. No visitor gets one because it came in: an administrator reads its source, sees its examples in a frame that cannot reach the panel, and approves exactly that content with the password, under Blocks. The checks on the source, the build and the examples run in the browser, so no site needs Node for them, and a block that does not pass cannot be approved.
- While such a block is not approved, without JavaScript and after an error, visitors and search engines get its fallback, made of other blocks. An error in one block never breaks the page.
- The page of such a block shows what changed since the version approved before and its fallback as visitors see it, keeps the last 10 approved versions, and goes back to one at once, after it shows what that would change. When an approved block does not pass the checks any more, the dashboard says so.
- Run blocks with code, under Site, Identity, stops all of them at once for every visitor. The approvals stay.
- AI agents can send blocks with code with the new tool submit_block, where an administrator allows it with Agents may send blocks with code, under Site, Identity. It is off, and no agent can turn it on, approve a block or change the switch. The agent reads what the checks found and corrects it.
- A section and a box can appear with a short movement when they first come into view, with Reveal in their settings. Without JavaScript, and for visitors who asked for less movement, the content is there at once.
- The new block Motion toggle is a button that stops and starts the movement of a page. Animated images, such as a GIF, go on. Put it in the footer of the site or in a page where much moves.
- A press on a button, an image or a styled text can act on another block of the page: open or close a window, show a tab or a slide, or open the menu of a navigation. Choose it under Action in the settings of the block. A dialog can have no button of its own, so that only a photo or a text opens it.
- The block Navigation can fold its links behind a menu button on a phone, with Fold in its settings. The text of the button is yours.
- The block Image can grow a little under the pointer, inside its frame. It stays still for visitors who asked for less movement.
- A page can always be light or always dark, whatever the visitor prefers, for a landing page with a design of its own. The choice is Colours, in the Page tab under Layout.
- The theme has a texture: Paper puts a fine grain behind the pages, in light and in dark colours, and the texts stay as easy to read.
- The theme has nine more fonts: Newsreader, Lora, Cormorant Garamond, DM Serif Display, DM Sans, Plus Jakarta Sans, Outfit, IBM Plex Sans and JetBrains Mono. The site serves them itself, and a page loads only the two of its theme.
- A section and a box can have a photo behind their content, with a dark, a light or a brand veil that keeps the text readable, a minimum height, and a choice of where the content stands in it.
- The new block Dialog is a button that opens a window with other blocks, for details that only some visitors want. In the builder it is open, so that you write in it like in the rest of the page.
- The block Styled text has a size that grows with the width of the page, for a large opening title, and can write a few characters from top to bottom.
- An agent can add an image to the media library with the tool upload_media: the file itself or a public https address, with the same checks as an upload in the panel. It needs a token with the scope write.
- An AI agent translates a page by sending only its texts, with the new tool translate_page: the blocks and the design are copied, the links lead to the pages in the new language, and the result is a draft.
- An AI agent writes an article in one call, with the new tool create_article: the page and its author, days, sources and categories are saved together or not at all, as a draft.
- The date fields of the admin panel open a calendar of the panel, in its language, and no longer that of the browser. The month and the year can be chosen from a list, and a date that is not needed can be cleared.
- The admin panel is also in Italian. Each person chooses the language in Your account, Appearance, and without a choice it is that of the browser. The site, its emails and the agents keep their own language.
- Translate no longer adds a number to a path that another page has: it says that the path is taken, and the path proposed to agents has no number either.
- A visitor whose browser prefers another language of the site reads, above the header, that the page is also in that language, with a link to it. The line can be closed, and stays closed until the tab is. It uses no cookie, and it is not on pages with the blank layout.
- Search engines are told where the page of a product, of a category of products or articles, or of what can be booked is in the other languages of the site, as they are for the pages that you build.
- At a glance, on the dashboard, counts the versions that AI agents propose and that wait for a person, as AI changes to check, and opens the list of their pages.
- A site with more than one language needs only one header and one footer. Each language shows those of the site with the texts that you translate, under Other languages in the settings of the site, and each link leads to the page in that language when it is public. An AI agent reads the texts that miss a translation and writes them. A language that has a header or a footer of its own keeps it.
- The addresses of a site with more than one language are proposed in order: the language of the site at the root, and the others under their tag, such as /it/chi-siamo, and /it for the home page. The builder fills in the path when you choose the language of a page, as Translate does already, and you can change it. An AI agent that saves a page elsewhere is told the usual path. No page is moved by itself.
- The new block Change of language, for the header, leads visitors to the same page in each other language of the site, or to its home page when that version is not public. It finds the addresses by itself, also of the products, the categories and what can be booked, and shows the languages by name, by code or in a menu. It uses no cookie. The first header that narvi:starter makes has it on a site with more than one language.
- Customise, on the dashboard, lets an administrator choose what it shows and where, for everybody who uses the panel: sections of one, two or three columns, with components that you drag or move with the keyboard. Reset to the default brings back the layout that every site starts with.
- The modules offer lists for the dashboard while they are on: the latest messages and articles, the orders to send, the next bookings, the addresses that visitors did not find and the most viewed pages. They appear when an administrator places them.
- An AI agent with the scope admin can read the layout of the dashboard and change it, from the same closed list of components.
- In Media, several images can be selected and deleted at once. Those in use stay, and each is named with a link to what uses it. The images can be sorted by age, name or size, and a new view shows those that are not used anywhere.
- The details of an image say where it is used, with links to the pages, the header, the footer, the blocks, the products, the offers and the authors.
- An agent can write the alternative text of an image of the library, and nothing else of it. It replaces a text that is there only when it says so. It can also list the images without one, and those that nothing uses.
- The checks of a page warn about an image that is no longer in the media library.
- The command narvi:media:orphans lists the files of the media library that belong to no image, and deletes them only with --delete and only when nothing uses them, not even a module that is off. narvi:doctor says how many there are.
- narvi:doctor warns when PHP accepts smaller images than Narvi does.
- The page of a block that is built from others shows what it is made of: each block in it, with the values it has and the settings it takes.
- With the module Articles, the menu has a list of the articles, with their author, categories, state and day. New article asks for a title and a path, and opens a draft that is an article already.
- With that module, Addresses lets an administrator choose the words in the addresses of the articles, the categories and the feed, for each language of the site, such as articoli and categoria. The old addresses of the categories and of the feed lead to the new ones. The articles that you have stay where they are.
- The builder and the settings of the site say soon when somebody else or an agent has changed what you have open, with who it was and a button to reload, and no longer only when you save.
- Checks names each section, grid, stack and box that holds nothing, because visitors see an empty space there. So do the warnings that an AI agent gets.
- The window that chooses an image takes a new one from your device too, and chooses it at once. Under each picture is its name, and a mark says which are made with AI and which have no alternative text.
- Ask an agent, in the builder, has a field for what you want to change, which goes into the sentence to copy.
- The list of pages has a view of the published ones.
- A button in the builder, with a keyboard on it, lists the keys. The question mark still does.
- When text could not be read on a colour of the theme, a button takes the nearest shade that passes, such as Use #616161.
- The history of the site and of a page is in pages, and shows only the changes of some days, or those that one person, one token or a local agent made, when you ask.

### Changed

- In the facts of the business, the page about you, the contact page and the page on how you work are chosen from a list of the published pages, with a search, and no longer typed as a path.
- The button of an unpaid booking that writes down a payment at the desk, its window and its entry in the menu say Mark as paid, and no longer Paid at the desk, which read like a state. Once nothing is left to pay, they say Correct the amount paid.
- An AI agent can add an image from any public page where it saw the picture: the MCP server and the skills narvi-build-page and narvi-import-page say so. It says where each one came from, and the rights are yours to settle.
- On the page AI of the panel the tools of each module that is on have a group of their own, with the name of the module, and no longer stand together under Other.
- The recent changes beside the numbers of the visits say each change of a page once, with how many times it was made that day, such as edit (blocks) ×3.
- A message of the contact form is marked as read as soon as somebody opens it in the panel, without a second button.
- Before you turn off a module, the Marketplace lists what is deleted for good, what stays and what to know while it is off, in place of one long paragraph. The command narvi:modules:turn prints the same lists. A module of your own that gives turningOff() a text must give it lists now.
- The screens of the panel, those of the modules included, say less and are quieter: shorter texts, the help of a choice in a tooltip, a mark only on what needs a look, and in most lists a click anywhere in a row opens it. What is said about money, tax, law, privacy or what cannot be undone stays in sight. Sign-in is now called Login in the menu. The public site does not change.
- At a glance, on the dashboard, is a row of counters at the top, each with its icon, what it counts and a link to its list. The requests to answer, the bookings with a problem and the prices to confirm open the list with only what they count.
- An administrator can close Set up your site and the warning about pages that have no text without JavaScript, on the dashboard. Customise brings them back. A local site starts without that warning.
- What the module Search engines called Pages to check is now Page reviews, in the menu and on its screen, and on the dashboard Page reviews due counts the pages whose review day has come. Give the site a header, on the dashboard, opens the builder of the header.
- The link to the license under an image tells search engines what it is.
- A block that something uses can no longer be chosen for removal, and its page says so. What uses it is named with its title, such as the page Our team, and leads there. So do the reasons why blocks were not installed, which are sentences now and name the entry of the package that does not belong there.
- The history says each change in words, such as who may publish, hiding from search engines or permission to train AI models, in place of the names of the fields. So it does for the AI agents.
- An AI agent can leave out the id, the version and the children of a new block: the block gets them, and the answer lists what was added. The answer to a change of a page, an article, a product or an offer also gives the new revision at its top.
- When an AI agent sends a block that is code, the refusal says only that, and no refusal repeats a whole block any more.
- You choose a language from a list that you search by name or by tag, and no longer type its tag: the language of the site, the others that you add, and that of a page. The AI agents choose from the same list. A language that a site has already keeps working, also when it is not there.
- After you restore an old state of the site, the panel opens where the change was that you undid, such as the theme or the builder of the header. The window that asks says that the languages added since stay, and when there is nothing else to bring back the panel says that nothing changed.
- Without Let the content train AI models, /robots.txt also asks Google-Extended, CCBot, Applebot-Extended, Bytespider and meta-externalagent to stay out, beside GPTBot and ClaudeBot. A site that has it off already asks them too from this release. The panel names them all.
- In /llms.txt the title over the pages of another language has its name, such as Pages in Italian.
- The AI agents read in the history who made each change and what it was, also Local agent, and a choice that is refused, such as a font of the theme, comes with the values that are accepted.
- The sections of the settings of the site, such as Identity, Theme and History, are always in sight, each with its icon: in a column beside the content, or on a phone in a row under the title. Header and Footer say that they open the builder.
- In the theme the wheel over the preview moves the page first, so that the fonts, the corners and the space below are not missed, and the preview stays where it is.
- In the builder the choices of a block are in words, such as Left, Small and Normal, in place of start, sm and Default (md), and the help under a field is one short sentence. The AI agents still get the values and all of the help.
- The Page tab of the builder is all groups, each with its icon. General, with the title and the path, is the first and the only one open at first, also for a page in more languages and for an article.
- The bar of the selected block and what the builder draws over the page have the colours of the panel, and no longer the dark blue of the site. So has the notice that an AI agent proposes something.
- The bar of the selected block no longer lies on another block: without free room above, it is inside the top edge of its own, or under a block that is too narrow for it.
- The preview of the builder leaves room under the page, so that its bar covers nothing at the end.
- The page that compares a proposed version with the public one gives each block its name and its place, such as Heading in column 2 of 3, in place of a type and a code.
- The history of a page and of the site always says who made a change: also Local agent, for an agent or a command on the server, and A deleted account, for a person who is no longer there. For changes from before this release it cannot tell those two apart, and says Local agent.
- In the builder a block dropped between two columns goes into the nearest one, and no longer beside them on a row of its own. One that you click, paste or move to a grid with columns goes into a column too.
- When a section goes away because its last block was moved, a message says so and has Undo.
- The buttons at the top of the builder stay in their places in all the states of a page, and none is cut off or covered on a small screen. That you have not saved is said under the title.
- For who uses a screen reader, each button that adds a block or a section in the builder says where, such as column 2 of 3.
- Every page of the panel uses the whole width of the window. Your images and the blocks are in more columns on a large screen, and the settings of the site and of your account are cards side by side.
- The main buttons of the panel say with an icon what they do, such as Save, Publish or Add, and each card has an icon beside its title.
- In the trash, a page that was just deleted is removed in 30 days, and no longer in 29.
- Every search of the panel looks and works the same: a button clears it, and Cmd or Ctrl with K goes to it. The window that chooses an image or a page no longer moves while it searches.
- A search of the blocks, in their list and in the builder, shows first those with the words in their name, and then those that only speak of them in their description.
- In the panel an error goes away as soon as you change the field that it is about, and what the last action came to, such as 7 of 7 uploaded, goes away when the next one starts.
- The panel says what to do about a field, such as Write a title or Start with https://, in place of the rule of the server. The answers to the AI agents stay as they were.

### Fixed

- While visitors cannot buy in the shop yet, the structured data of a product says its price and currency and no longer that it is in stock. The files for the sales channels stay as they are.
- The dialogs that cancel a booking or an order, and the one that undoes a change, close with Back and no longer with Cancel, which in Italian was the same word as the action itself.
- When a night is taken, a new booking in the panel proposes near days and not near times, and the page where visitors book speaks of a day or a time.
- The lowest price in the list of the booking offers, and the price before in the list of the prices to confirm, have the decimal sign of the language of the panel.
- The preview of a markup block that waits for approval is made smaller to fit the panel, and no longer scrolls sideways. The block still has the width that you choose.
- An AI agent that sends a markup block with mistakes in its settings and in its markup or style gets all of them in one answer, and no longer those of the markup only after the others are corrected.
- The SEO check shows the links of a page to the same address that leads nowhere once, with how many there are.
- A block whose action lists something that is not a text among what it can do is refused with the reason, and no longer with an error of the server.
- The tool create_article says that no path can be made from a title without letters or digits, together with the other mistakes, and asks for the language of the text.
- After too many attempts to log in, with a password, with a code or with a passkey, the page says how many seconds to wait. Before, the message of the last wrong attempt stayed.
- A wrong code of the two-factor authentication and the errors of a passkey are in Italian when the panel is.
- An access token with a last day in the past says in Italian too to choose today or a later day.
- A text of a markup block that moves with the scroll of the page is no longer hidden for good in a browser without that kind of movement, such as Safari before 26: it stands where it is without the movement.
- The command narvi:starter says what to run when the database does not answer, also on a site where a block waits for an approval. There it stopped with the raw error of the database.
- The panel in another language names a module that is off in that language too, in the history of the site and in the message after you turn it on or off.
- Installing or removing a block asks for your password first, and then opens the window: what you chose is no longer lost. When the panel asks for the password after any other change, it says that nothing was changed yet.
- For visitors who asked for less movement, or stopped that of the page, a movement that would start later no longer starts at all.
- An address such as /admin/site#theme opens its section also when you type it on the open page, and those of the header and the footer lead to their builder in place of Identity.
- When you add a redirect, Enter sends the form also from the box Gone for good.
- In the builder a click on a block under Add puts it at the end of the selected section also when the mouse moves a little, however long you press. It did nothing, or on a small window it made a new section.
- Reload, in the builder and in the settings of the site, no longer makes the browser ask whether to leave. The window that restores an old state has that button too, when somebody else changed the page.
- After a save that was refused, Checks counts only what there is to fix, and says each thing once.
- On a server whose PHP has Imagick and not GD, an image is read only as the type that it has in the library, a GIF gets copies in its own size and no longer fills the disk when it holds many pictures, and a photo for print is measured in its own colours when it is chosen as the image behind the pages. An image that moves is refused there with either extension.

### Security

- Two libraries of Narvi, Carbon and the PKI framework, are updated because of security advisories.
- The page for a forgotten password gives the same answer whether an account has the address or not, and so does a link to choose a new one that is not valid. Neither tells a stranger any more who has an account, also when the mail is slow or cannot be sent: that goes to the log.

### Upgrade notes

- The version before does not know markup blocks. If you go back to it by hand, it says so in its log and leaves them out, with the blocks inside them: the pages that use one are shown without it, and keep it for when you update again. It does not know the approvals either, and leaves them where they are: after the next update each block has the answer that it had.
- The version before does not know blocks with code that came in at runtime. If you go back to it by hand, it says so in its log and leaves them out, approved or not, with the blocks inside them and without their fallback: the pages that use one are shown without it, and a public page or a header with one cannot be saved there. Their files, approvals and versions stay, and the next update brings back what visitors had. The files in storage/app/public/blocks stay on the disk meanwhile, and no page asks for them.
- The version before does not know the texture Paper and the nine new fonts. If you go back to it by hand while the theme uses one of them, the site shows the default theme. Before you go back, choose None and a font from before in the theme.

## [0.3.0] - 2026-12-25

### Added

- With the module Shop or Bookings, visitors can choose Klarna beside the card, and pay on a page of Stripe that takes only Klarna. Choose it in the settings of Stripe under Integrations, after you read there what Klarna asks of a business. It is off for a new connection, and left out for a company, for what is sent later and for a deposit. For stays, tours and down payments Klarna wants an approval first. Once you saved a choice, a buyer who pays in US dollars and may not use Klarna does not see Link either, because Klarna can be chosen in it too.
- With either module, the test of Stripe under Integrations says whether Klarna is on in the Dashboard of Stripe.
- A module Bookings, off at first: rooms by the night, tables, tours with places and appointments, with prices, opening hours, closing days, deposits and the time zone of the place. No place is given twice, also while somebody is paying.
- With that module, a calendar by month, week and day, bookings made by telephone or at the desk, moving and cancelling them, and what was paid at the desk. An administrator gives money back, and downloads a file for the books.
- With that module, trying a date on an offer shows what a visitor would be offered, and which row of the price list gives the price.
- With that module, visitors see what is free under /book, book in English or Italian, and pay in full, a deposit or on arrival. An address under /book or /booking that a page of your site has is taken over once an offer is public.
- With that module, who booked has a page of their own to pay, cancel or withdraw from the contract, and gets a mail about each change. You get one for each new booking, and when something needs you.
- With that module, two blocks show what can be booked on any page, all of it or one offer with its next free times, and lead to where visitors book. The pages of the offers are in the sitemap.
- With that module, an agent says what is free and what it costs, writes the texts of an offer, and reads the bookings without the names. It books, cancels and gives back nothing.
- With that module, an offer can wait for your answer: a visitor asks and pays nothing, the place is held, and you accept or refuse it with a reason under Bookings. Without an answer in the hours that you choose, 48 at first, the request ends by itself. What is paid online is asked for after you accept.
- With that module, children can be counted apart from the adults: you name each kind, such as Children 3 to 12, and choose a price, a percentage of the price of an adult or nothing, and whether they take a place. The page, the mails, the panel and the list of who comes say how many of each come.
- With that module, a room that you also sell on Booking.com, Airbnb or another site: add the iCal address of that site to the resource, and what is busy there cannot be booked here. Narvi reads it every 15 minutes. When both sold the same nights before one read the other, nothing is cancelled: the booking gets a problem, and you decide. The dashboard says when a calendar was not read for hours, or only in part.
- With that module, each resource has a calendar for other sites at a secret address, which says when it is taken and never by whom. Those sites read it when they want to, often only every few hours, so until then they can still sell what was booked here.
- Turning that module off deletes the bookings that nobody paid and the tests. Everything else stays. Download the list of who comes first: the confirmed bookings stay valid, and the panel does not show them while it is off.

### Changed

- In the shop, a mail that waited long no longer says what is not true any more, such as to pay again an order that is paid. It is left out, and one about a failed payment names the moment until which the buyer can pay, or says that it is too late.
- In the shop, the mail with somebody's orders goes to the address written on each order, not to the spelling typed in the form.
- A connection to Stripe made before this release works as it did, also with Klarna when it is on in the Dashboard of Stripe. The next time you save its settings you choose whether to offer Klarna.
- In the shop, the mail that confirms an order, the page of the order and the panel say with what it was paid, such as Stripe, by card, or Klarna, once Stripe tells. When it does not, they say only Stripe.
- In the shop, of two people who save who sells for the first time at the same moment, the second is told, and nothing is lost.
- In the shop, an order, a payment or a refund that goes wrong in the scheduler no longer holds up the others.
- In the shop, a buyer who finishes on the page of Klarna after the page of Stripe ended is not lost: Narvi asks again for some hours.
- On the page of an order that is not paid, the button to pay and the one to cancel stand side by side on a wide screen.
- In the shop, the page VAT abroad writes the day of the last save as the other pages do.
- The question before you turn the module Measurement off says what is deleted for good: the orders and the forms that a tool was still to be told.
- The question before you turn the shop off says that a dispute or a refund made at Stripe or PayPal is not noted meanwhile. Look there when you turn it back on.

## [0.2.1] - 2026-12-24

### Added

- With the module Shop, a cart, a checkout and orders, which open to visitors once all that selling needs is there.
- With that module, an administrator sets where the shop delivers, how and for how much, a pickup, and the VAT that a buyer in another country of the European Union pays. Narvi computes with the rates that you enter, and gives no tax advice.
- With that module, discount codes: a percentage, an amount or free delivery, with dates and a number of uses.
- With that module, the page Selling says who sells and by which rules, and what is missing before visitors can buy: also the pages with the conditions, the privacy and the withdrawal, which you write.
- With that module, an order keeps its pieces while the visitor pays, so two visitors cannot order the last one.
- With that module, Stripe and PayPal to connect under Integrations. A visitor pays on their page, and an order is paid only when the provider says so to the site. With test keys an administrator can try it all.
- With that module, a page Orders: what to send, what needs a person, and a file for whoever keeps the books. An administrator cancels an order or gives back all or a part of the money, after typing the password.
- With that module, a buyer gets a mail when an order is confirmed, sent, cancelled or refunded, and the shop gets one for each order and each problem. The conditions come with the confirmation. The site needs a mail server and the line of cron: without them the shop does not open.
- With that module, a buyer needs no account. Who lost the address of an order gets it again by mail, and who wants an account signs in with a link in a mail, without a password. Customers are never users of the panel.
- With that module, a buyer withdraws from the contract on the site, as European law asks since 19 June 2026, and gets a receipt. The page Withdrawals of the panel shows it, and a person gives the money back.
- With that module, an AI agent reads the orders without the name or the address of the buyer, says what is missing before visitors can buy, and marks an order as sent. It cannot refund, cancel or change a rate.
- With that module and Measurement, the tools that a visitor agreed to hear of a checkout that begins and, on the page that thanks for it, of the purchase.
- With that module, search engines read on the page of a product how it is delivered and whether it can come back, once visitors can buy.
- With that module, a product says whether a buyer can send it back.
- With that module, pieces that were paid and not sent yet are kept for who paid, and are not sold again when you add to the stock.
- With that module, giving up an order never takes money, and a payment service that does not answer holds nobody for more than a day.
- With that module, a buyer whose payment failed gets a mail and has a day to pay again.
- With that module, the settings under Selling and VAT abroad are not saved over a change that somebody else made in the meantime.
- A page that no tool may measure, such as that of an order, is loaded again without the tools of the page before. No address with a secret in it goes to a tool or to the list of the missing addresses.
- A service under Integrations counts as connected anew when you type its key again.
- Under Integrations, a service that sends messages to the site says to which address, before you connect it.
- A module can refuse for a moment to be turned off in the Marketplace, and says why, such as while a visitor is paying.
- With that module, an AI agent cannot get past the limit of the prices with many small changes, and its first price of a variant waits for an administrator also in a draft.
- With that module, a stock that an order changed while you were writing is not overwritten.
- With that module, what an administrator takes out of a sales channel leaves its file at once, and turning the module off deletes the files.
- With the module Articles, a page or a redirect can have an address under /articles/category/ while no category is there.
- With the module Shop, a variant can be added to a public product: visitors see it once it has a price. The settings of the shop have its time zone, which decides the last day of a reduction.
- With that module, an AI agent that publishes a product or moves it to another category changes no sales channel until an administrator confirms it.
- A page or a redirect can have an address under that of a module, such as /products/size-guide, while the module has nothing there.
- A visitor who agrees to be measured while looking at a product is counted as looking at it.
- With the module Shop, a file of your products for Google Merchant Center, Meta, ChatGPT Ads and TikTok, made again every hour at a secret address. An administrator connects each channel under Integrations and can change the address.
- With that module, a page Sales channels. An administrator puts categories or single products in each channel, with a reason that stays in the history, and nothing goes to a channel before.
- With that module, a check says what each channel would refuse, on that page and next to each product. A product with an error stays out of the file, and a file that becomes much smaller waits for an administrator.
- With that module, an AI agent can read that check, and can ask for a category or a product to go to a channel. An administrator confirms it.
- The image at the top of a page loads at once, before the others and without waiting for JavaScript.
- The page for an address that does not exist speaks the language of the site: Italian so far, and English for the others.
- A choice for the crawlers of AI search and another for those that collect text to train AI models. Both may read the site until you change it.
- An icon for the site, from the media library.
- Fields for the codes that prove to Google and Bing who owns the site.
- Redirects from any address of an old site, with capital letters, dots, accents or the page numbers of WordPress, also many at once from a CSV file or through an AI agent.
- An address whose page was removed on purpose can say so to search engines, with the status 410.
- Links to a page on social networks and in chats show a light JPEG in place of the original image. After the update run narvi:media:variants once for the images you already have.
- A title for search engines and shared links on each page, with a preview of both.
- A credit for each image, with who made it, when and its license, which the image and the gallery can show and search engines can read.
- A quotation can link to where its words can be checked.
- The dashboard, the Site page and narvi:doctor say when the pages have no text for readers without JavaScript, such as the crawlers of some AI services. For narvi:doctor it is a warning, or a failure when server-side rendering is on and does not answer.
- What looks like spam in the contact form is kept in a list of its own for 30 days, and no longer dropped, so a real message is not lost.
- The contact form shows its confirmation and its errors also without JavaScript, on a site with server-side rendering.
- A first link, for who uses a keyboard, leads past the header to the content of the page.
- Each page tells search engines, in the vocabulary of schema.org, its title, its description, its image and the public pages above it.
- A setting, off until you turn it on, with which only a person changes what visitors see. AI agents then save drafts and propose changes.
- An AI agent can leave a new version of a public page next to it. A person compares the two and accepts or refuses it in the panel.
- A block of a module can show what the site knows when the page is opened, such as the newest products. The page stores only what to ask for.
- Modules can add public pages with the header, the footer and the look of the site, and list them in the sitemap.
- A Marketplace in the panel, where an administrator turns the functions that come with Narvi on and off. The contact form stays on until you turn it off. Turning one off keeps its data, and says first which pages lose a block.
- An AI agent can read which of those functions are on, and cannot change it.
- When a block inside a section is no longer there, visitors lose only that block and not the whole section.
- A page Integrations in the panel, there when a module has a service to connect. It shows whether each one works and its last error. An AI agent can propose the settings, never a password or a key, and only a person connects a service.
- The pages can say what visitors do, such as a form that was sent, to a tool that a module connects. Without one nothing is measured and nothing is loaded.
- A module Search engines, off until you turn it on in the Marketplace. It checks the published pages for what makes them hard to find or to trust, such as a link that leads nowhere, and an AI agent can read the same list.
- With that module, a list of the addresses that visitors asked for and did not find, with a button that creates a redirect. It keeps nothing about who asked.
- With that module, a form for the facts of the business, such as its address and opening hours, which search engines and AI agents then read. Search engines also read the questions and answers of a page.
- With that module, a day on which to check a page again. The dashboard says how many pages are waiting.
- With that module, two services to connect under Integrations. Google Search Console says once a day how often each page was shown and opened and what people searched for, and an AI agent can read it. IndexNow tells Bing and other search engines within minutes when a page is published, changed or removed.
- Each public page is also there as Markdown, at its address with .md at the end, and /llms.txt lists them, for the AI services that read a site. A site hidden from search engines, or closed to AI search, has neither.
- A site can have more than one language. Each page has its own, a page and its translations are tied together, and search engines send each visitor to the right one. Each language can have its own header and footer.
- A button in the builder starts the translation of a page as a draft, with a copy of its content for a person or an AI agent to translate. The list of pages shows the language of each and its other versions.
- An address that does not exist answers in the language of the pages near it.
- The errors of the contact form are in the language of the page, for now in English and Italian.
- A module that starts off, Articles. In the builder a page can say who wrote it, on which day it was published and when its content really changed, who reviewed it, where its facts come from and its categories.
- With that module, a list of authors, who need no account: their role, what they know, their qualifications, a picture, their profiles and the page of the site about them.
- With that module, tools with which an AI agent reads and fills in all of this. It never makes up an author, a review, a day or a source.
- With that module and Search engines both on, the SEO check asks who wrote each article without an author.
- With that module, four blocks show visitors who wrote an article and on which days, its sources, its author, and a list of articles that changes by itself when one is published. Search engines are told the same and nothing more.
- With that module, a page for each category and an RSS feed, in each language of the site. The first pages of a new site then include a draft for the list of the articles.
- Each part of a list that has more than one page is an address of its own for search engines.
- The pages can also say that a visitor pressed a link to another site or to a file, such as a PDF.
- A tool that measures visitors, connected by a module, is never loaded before the visitor agrees.
- A module Measurement, off until you turn it on in the Marketplace. Its block asks visitors whether tools for statistics or advertising may measure them, with a yes and a no that are as easy as each other. It appears only when a connected tool needs an answer.
- With that module, a button for the footer with which visitors change their choice. Withdrawing it deletes what the tools left in the browser, as far as a site can.
- With that module, a page Consent in the panel: the words of the question in each language, the policy page, and which tools for statistics need no consent, signed by an administrator. Visitors are asked again when the words change, and when the settings of a tool do.
- That module connects Google Analytics, Matomo, Plausible, PostHog and Umami for statistics, and Google Ads, Meta, OpenAI and TikTok for advertising. An administrator chooses them under Integrations, and none is there by itself.
- With that module, an AI agent can read what the site can measure and which tools are connected, with the name that each gives to an event. It cannot change the consent.
- With the module Measurement, a page Results with what Google Analytics, Matomo, Plausible, PostHog or Umami counted, next to what changed on the site, once you add the key that reads the numbers. The builder shows those of each page, and an AI agent can read them.
- With the module Measurement, Meta, OpenAI and TikTok can hear from the server too that a form was sent, once you add their key, and only for visitors who agreed. They count it once.
- With the module Measurement, Global Privacy Control or Do Not Track in a browser is a refusal, also when it is turned on after a yes.
- The key of a service is deleted when its address changes, so it never goes to another server: type the key for the new one.
- With the module Shop, each published product has a page with its price, its stock and an address for each variant, each category has one with its products, and both are in the sitemap, in the data for search engines and as Markdown.
- With that module, two blocks show products on any page, a list or a chosen one, always with the price and the stock of that moment. The measurement tools are told which products visitors look at.
- With that module, the panel says which pictures a sales channel would refuse, and lets a person say which texts an AI wrote.
- The media library says how an image was made, such as with AI. It reads it from the file, a person can change it, and the copy for shared links and sales channels carries it.
- A module that starts off, Shop. It keeps products with their variants, codes, stock, VAT rate, pictures, categories and texts in each language of the site.
- With that module, every price that visitors could see is kept. A sale price is shown as a reduction only from the lowest price of the 30 days before it, which Narvi works out, and one that is no reduction is refused.
- With that module, an AI agent can read and describe products, and change prices with a token of an administrator. A change of more than 20% waits until an administrator confirms it, and the limit can be changed.

### Changed

- The panel has a new look: the menu groups the screens of each module and counts what waits for you, the top bar says where you are, and a price that an AI agent asks for is confirmed or refused right above the list of the products.
- The licence is now the Functional Source License, Version 1.1, MIT Future License (FSL-1.1-MIT): any use except a product or service that competes with Narvi, and each version becomes MIT two years after its release. Version 0.1.0 stays under the MIT licence.

## [0.1.0] - 2026-12-23

### Added

- Pages made of blocks, with drafts, a history that can be restored, a trash, and redirects from old paths.
- A visual builder for pages, for the header and for the footer.
- Blocks, from layout blocks to ready-made sections, and composite blocks that are installed without a build.
- A theme with colours, fonts, corners and spacing, checked for contrast.
- A media library that shows each image at the right size.
- A contact form, as the first module.
- An MCP server, local and over HTTP with access tokens, through which an AI agent builds and manages the site.
- The commands narvi:install, narvi:doctor and narvi:starter, which install a site, check it and give it something to edit.
- An archive of each release, with its packages and its assets, so that a server needs only PHP and PostgreSQL.
- Updates from the panel, in the terminal or at night, only to releases signed by the project, with a copy of the database and a way back when one fails.
- A daily look for new releases, with a mail to the administrators when one fixes a security problem.
