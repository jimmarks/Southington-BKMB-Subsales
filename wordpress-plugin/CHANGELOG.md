# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased] - development only, not for this season

### Added (prototype, behind a switch)
- **Sales Maps prototype** (Subsales -> Sales Maps (prototype), admins only). Draws a season's numbered maps from the town's parcel addresses and OpenStreetMap roads: neighbourhoods are bounded by main roads, then grouped to about 450 walkable houses per map. Shows a capacity check (walkable houses against kids x team-days), a per-day handout suggestion (bigger teams first, each team's maps kept together, everyone scaled down evenly when the town runs short), and an overlay of where teams really sold on a past day.
- No-sale marking that carries over between seasons: whole street, a range of house numbers (or one house), or a drawn area, each with a reason, for this season or for good. Private roads from OpenStreetMap arrive as suggestions for an admin to confirm. Main roads are marked don't-walk and can be flipped.
- Driver's map at /driver-map/: sign in with name and phone (the driver sign-up's check), see today's map and the outline to stay inside, mark streets Done / Part (with a note) / Undo, and report a street (no soliciting, construction, unsafe, no sidewalk). Reports wait in the admin's No-sale queue to be closed for the season, closed for good, or dismissed. Drivers never see which houses bought.
- Map boundaries fit together like puzzle pieces: they never overlap, each street sits wholly on one map, and where two maps meet across a don't-walk road the road is the edge. Neighbouring maps get different tints; the driver's view and the sheet grey out everything that isn't the team's area.
- Maps lined up per team: the first map in a handout is open, the rest wait as "up next". A driver taps "We're done with this map" or "This map doesn't work" (with a reason); the next map opens. With nothing lined up, the driver picks from the three nearest maps no team has today. Admins see each team's maps as working / up next / done / didn't work / driver took it.
- Live driver locations for admins (Hand out -> Show drivers): from the driver map while it is open, and from the sales app's heartbeat when a driver has that open. Driver-map positions are deleted at the end of the sale day; the driver page says so.
- **Dev driver app at /portal-dev/**: the real sales app (same app.js, same data) with a Money | Route tab bar in the driver view. Route shows the street the car is on (from GPS) with Street done / Part done / Report, the next open street with Directions (Apple Maps on iPhone, Google Maps, Waze), the map lineup buttons, and a Whole map button - tap any street for its buttons and directions. No service worker, so it never touches /portal/; sign-in is limited to the Sales Maps testers and offers the teams they drive today in any season.
- Driver view opens on a phone from a QR code (Hand out -> Driver view).
- Black-and-white printable sheet for any team-day (line styles, not colour) with a street checklist.
- Off for drivers until the `subsales_routes_prototype` option is set; admins can preview any team-day's driver view and sheet. Road data lives in uploads/subsales-routes/roads.json (Geofabrik Connecticut extract, ODbL).

## [3.85.0] - 2026-12-15

### Changed - delivery manifests
- **Where a stop is comes only from the address typed on the order.** The seller's GPS is never used as a location (it could be a parking lot across town), and a street with the same name but a different type ("Washington St" vs Washington Dr) is no longer taken as a match. Out-of-town addresses must match the town they name, so "Gwen Rd, Meriden" no longer lands on Southington's Gwen Rd. Anything not found exactly is listed as an address problem at the top of that seller's stops. The same rules drive the Address Coverage Report.
- Google is only trusted when it finds the house itself (rooftop or street-number range); a street- or town-level guess is flagged instead of routed.
- **Units are kept and printed.** Two orders to the same building only become one stop when the unit matches too. Delivery notes print under the address.
- **Orders not on any manifest print on their own first page**, with the reason, instead of only appearing on the Breakdown screen.
- **Directions QR codes are back**: one per leg of up to 9 stops, printed at the start of the leg. Each holds a short link (/r/CODE) that opens Google Maps directions from where the driver is through those stops, so the code is small and scans from paper.
- Every page shows the seller, their team, the delivery date and "Page N of M". Manifests are ordered by team, then name. Packing lists count from the orders (a product removed mid-season still counts) and show the number of stops.
- The Delivery page has a Season picker (rehearse on an earlier season) and now shows its error messages. Sale-day grouping uses the local date, not UTC.

### Fixed
- The Administrative CSV exported every season's orders; now only the current season's.
- Editing an order in admin wiped the unit the app had saved.
- The Google lookup cache never saved anything (missing key), so every run re-asked Google.

## [3.84.4] - 2026-12-11

### Security
- Kids' sign-up page: switching team and dropping a day now need a two-hour token that the page gets when the family looks themselves up, and the sign-up must belong to that child. Before, the sign-up's number alone (which counts up from 1) was enough to move or cancel anyone's day.
- Looking up a child's sign-ups needs the name as well as the phone (same check as the driver page). A wrong name gets the same empty answer as an unknown phone.

## [3.84.3] - 2026-12-11

### Changed
- Card checkout asks Square for Apple Pay, Google Pay and Cash App Pay by name, with Afterpay and bank (ACH) payments off - ACH takes days to clear, so the seller's screen would never show paid.

## [3.84.2] - 2026-12-11

### Changed
- Parents are left out of the season seller sheet (Users page export), the step-3 "Who is selling this year" list and the roster count. A parent is someone whose most recent sign-up was to drive. Parents are never ticked, unticked or retired by step 3, and a pasted seller row using a parent's phone is refused with a note instead of renaming the parent.
- Text Messages (desktop) has the same This season / All seasons switch as the admin app, defaulting to this season, with a notice when older seasons have unread texts.

## [3.84.1] - 2026-12-11

### Changed
- The driver hand-off identifies the driver the same way the rest of the sales app does; the extra signed token from 3.84.0 is gone, so nobody has to sign in again.

### Added (Sales Maps prototype)
- "Try it on your phone": admins list people who may sign in to the driver map before it is switched on, and pick the team-day they see (Hand out -> Use for phone demo). On a day they really drive, they see that instead.

## [3.84.0] - 2026-12-11

### Added
- **Driver hand-off.** The driver's money screen has "Hand off to another driver": enter the new adult's name and phone, and they become a second driver for that team today (nobody is removed). The screen reminds both to count the cash and checks first. The new driver signs in to the sales app with that name and phone.
- **Admins can add a driver for today** from the admin app's Dashboard ("Drivers today" lists every team selling today and its drivers), for when the first driver has already left.
- A phone number already on file must go with the same name, and a child selling this season can't be made a driver.

## [3.83.0] - 2026-12-11

### Added
- Kid sign-ups can close at a set time per season (Set Up Season -> Kid sign-ups), or be closed / reopened by hand. When closed, the kids' sign-up page shows a notice and new sign-ups and new teams are refused; existing sign-ups can still switch team or drop a day. The driver sign-up is not affected.

## [3.82.0] - 2026-12-10

### Changed
- Admin app texts are scoped to the current season by default, with an All seasons switch and a banner for older unread threads.

### Fixed
- Text times in the admin app were five hours late.

## [3.81.3] - 2026-12-08

### Changed
- The Users page template / export / import now use the season seller sheet from Set Up Season. The old importer is left in place, unlinked.

## [3.81.0] - [3.81.2] - 2026-11-20

### Added
- BKMB SubSales Admin, a phone app at /admin-portal/ for running a sale: dashboard, texts with replies, order search and edits. Sub Sale Manager role, 12-hour sign-in, login lockout.

### Fixed
- Orders list and chat screen no longer scroll sideways.

## [3.80.0] - 2026-09-29

### Added
- **A full device snapshot whenever someone is being logged.** One entry covering the phone and everything around it: battery level and whether it is charging, network type, speed and round-trip time, whether it is online, what the browser will and will not allow (location, notifications, camera, storage), where it is if location is already permitted, screen and window size, dark mode, time zone and the device's own clock, free and used storage, which app version and service worker it is running, and how many orders are still waiting to sync. Taken when logging starts, again every five minutes, and immediately when a location attempt fails.
- It never asks the seller for anything &mdash; location is read only when already permitted, so no dialog appears at a doorstep &mdash; and it carries no customer or seller details. Queued orders are counted, never read.

## [3.79.0] - 2026-09-29

### Added
- **A failed &ldquo;Use my location&rdquo; is now recorded.** It used to tell the seller on screen and write to the phone's own console, which nobody can read from a doorstep &mdash; so the one thing worth knowing never left the device. The log now says whether the location was refused, unavailable or timed out, whether it is an iPhone, whether the app is installed to the home screen, and what the browser separately reports the location permission to be. A browser with no location support at all is recorded too, rather than looking like nothing happened.

### Fixed
- Location events were skipped unless logging was already switched on at that instant, which defeated the holding buffer added in 3.78.1 &mdash; the very events it exists to keep.

## [3.78.2] - 2026-09-29

### Fixed
- **View did nothing on any log line that arrived while you were watching.** The button was wired up only for the rows present when the page opened, so entries added by the live feed &mdash; which is every line you are waiting for &mdash; had no working button. It now works on every row, and an entry with no extra detail says so instead of opening a blank box.

## [3.78.1] - 2026-09-29

### Fixed
- **Events in the first seconds of a session were thrown away even when that person was being logged.** Whether logging is on is only known once the app has asked the server, and anything recorded before the answer arrives was discarded &mdash; including the location prompt, which happens at login. Watching someone and still catching nothing is the worst possible outcome for a debug tool. Those events are now held and sent once the answer comes back, marked as having happened earlier.

## [3.78.0] - 2026-09-29

### Fixed
- **Turning on logging for one person did nothing if their app was shut.** The app only learned it was being watched from the reply to a heartbeat, every 30 seconds, so a watch switched on after someone closed the app never reached them &mdash; and even with it open the first half minute was lost, which is exactly when a location prompt happens. The app now asks at startup as well, so logging is on from the first moment.

### Added
- **A &ldquo;Currently logging&rdquo; panel on the App Sessions screen.** It lists everyone being watched whatever the session list happens to show &mdash; a watched person could drop off the ten most recent sessions, taking the Stop button with them &mdash; and says when each person's app last checked in. If that is before the watch was switched on it says so plainly: nothing is being collected, ask them to open the app.

## [3.77.2] - 2026-09-29

### Changed
- The driver sign-up page now says, under *Your Child's Name*, that a parent wanting to change their own days should use the link below &mdash; so a returning parent is not left typing their own details into a box asking for a child's.

## [3.77.1] - 2026-09-29

### Fixed
- **A parent could sign up as a driver using their own details where the child's belong.** Drivers are stored alongside sellers, so entering a parent's own name and phone found them and offered their *driving* days as days to drive &mdash; an adult could attach themselves to themselves, or to another parent, and end up in the season with no child behind them. Only a seller's own selling days can be driven now, checked both when looking the child up and when the registration is actually written.

## [3.77.0] - 2026-09-29

### Fixed
- **A donation-only order could never be paid by card.** Those orders carry a placeholder phone number, because there is nobody to deliver to and no receipt to send, and Square rejected it outright &mdash; which failed the whole payment link, so no QR code ever appeared. A number that cannot be real is now simply left out of what we send Square, and the customer is asked for one there if it wants one. A donation on its own now reaches the QR code like any other order, and the donation is charged.
- **The order total could sit at $0.00 with a donation typed in.** The total only recalculated while someone was typing in the donation box, so a donation filled in by the app &mdash; restoring a saved order, opening one to edit, or switching on donation-only &mdash; was not counted on screen. The amount actually charged was always right; the figure on the seller's screen was not.

## [3.76.2] - 2026-09-29

### Fixed
- **&ldquo;Could not start the digital payment&rdquo; when the app was opened without the www.** The site answers on both subsales.southingtonbkmb.com and www.subsales.southingtonbkmb.com, but the app's address is the www one. On the bare address the browser has to ask permission before sending anything, and WordPress's fixed list of allowed headers did not include the ones the app uses to say who the seller is &mdash; so the browser refused and the payment request was never sent at all. Nothing reached the server, which is why nothing appeared in the logs. Cash and check were unaffected, as was the same seller on the www address.

## [3.76.1] - 2026-09-29

### Security
- **The name on the driver sign-up is now a real check.** It used to pass whenever either name contained the other, so with a working phone number the single letter "a" returned a child's full name and every day they are selling. It now wants the child's full name in any order, or one whole word of it &mdash; "Mike" for Mike Miceli is fine, "M" is not.
- **A wrong name and an unused phone number now give exactly the same answer.** They used to differ, which told anyone guessing which numbers belonged to a real child, so working numbers could be collected first and names guessed afterwards.

## [3.76.0] - 2026-09-29

### Added
- **Digital orders now show what Square came back with.** Opening a card order shows a Digital payment panel: whether it succeeded, the amount (with the convenience fee broken out when there is one), the Square payment and order IDs, our own attempt ID, who took it, and when it started and settled — plus the refund ID once refunded. An attempt that failed, expired or was cancelled shows too, marked as such, since that is exactly what someone is looking for when an order looks wrong. Cash and check orders are unchanged.

## [3.75.3] - 2026-09-29

### Fixed
- **A white band under the order form on iPhone.** The page set the body to exactly one screen tall, which combined with hiding sideways overflow meant the form was clipped at one screen and scrolled inside that box, and the notch/home-bar padding sat outside the height and painted as empty white below the content. Reported on Chrome for iPhone; every iOS browser was affected. The page now grows with the form.

## [3.75.2] - 2026-09-25

### Added
- **Jump straight to a team from a person's days.** Each row on the Users tab links to that team on the Teams tab, already opened and scrolled to, so you can go from "who is this seller with on Saturday" to the whole team's day without hunting for it. On a seller's row it sits next to the team dropdown; on a driver's row the team name itself is the link.

## [3.75.1] - 2026-09-25

### Changed
- **A parent's record no longer pretends they are a seller.** Opening a driver showed "Selling days", a team dropdown on every row, and named them as their own driver. They now get "Driving days" — the date, the team, and which child they are driving for — with no team control, because a parent follows their child rather than picking a team.
- **A seller's days no longer name the driver**, which is team information and is on the Teams tab. The column now only speaks up when it matters: an amber "No driver" on a day nobody is driving.
- **The people list shows active people by default**, with an All toggle that brings in inactive ones and says how many there are. Whoever is currently open stays visible either way.

### Fixed
- An admin could move a parent to a different team from the parent's own record, leaving them driving for a team their child is not on. The control is gone for drivers.

## [3.75.0] - 2026-09-25

### Changed
- **Teams and Users rebuilt around dates.** The Teams tab no longer shows *Available Users* and *Available Teams*; it lists only the teams that exist, sorted by their next selling day, and opening one shows its scheduled dates with who is selling each day and that day's driver. Days with no driver are called out.
- **The Users tab is about one person.** Pick someone from the list (or add a new one) and their details and their selling days are on the same screen: each day with its team, that day's driver, and a Remove. Adding a day is one row — pick a date, pick a team, Add.
- **Admins can now change a seller's days and teams**, which was not possible before.

### Fixed
- Admin changes to a signup now follow the same rules as the seller's own page. Removing a day takes a linked driver off it, and moving a seller moves their driver or takes them off if the new team already has one. The admin screens wrote to the table directly before, so none of that happened.
- The admin list of a seller's days showed previous seasons' days alongside this season's.

## [3.74.2] - 2026-09-25

### Changed
- **Save Order moved to the bottom right of the order form, Clear Form to the bottom left.** They were the other way round, so a thumb reaching for Save crossed the red Clear button on the way. Save is now the big button under the thumb; Clear is smaller, outlined rather than solid red, and a good gap away.

## [3.74.1] - 2026-09-24

### Fixed
- **Removing a day meant you could never sign up for it again.** Taking yourself off a sale day marks it cancelled rather than deleting it, and signing up again treated that cancelled day as one you already had &mdash; so it skipped every date, created nothing, and told the page it had succeeded. The date came back blank and there was nothing to show. A seller hit this nine times in a row tonight. Signing up for a day you previously removed now puts you back on it.
- A sign-up that creates nothing is recorded as a warning instead of &ldquo;Signup completed&rdquo;.

## [3.74.0] - 2026-09-22

### Changed
- **One driver per team per day.** A second parent can no longer sign up to drive a day that already has a driver. They see that day with the driver's name and phone number instead, so the two parents can talk it over. Before this, whoever signed up last became the driver and the previous one was quietly turned into a seller on the team.
- **When a child removes a day, their driver comes off it too** &mdash; they drive as a pair. The driver is emailed, the child is told their driver is off that day as well, and the team shows *Driver missing* until a new parent signs up, so the subsales admin knows who is actually driving.

## [3.73.0] - 2026-09-22

### Changed
- **A driver now goes with the child they signed up through.** A parent and their child are a pair representing a team. When the child switches teams, their driver moves to the new team with them &mdash; unless that team already has a driver, in which case the existing driver stays and the moving parent is taken off that day. The team left behind shows *Driver missing*, as it does for any team without one. The child sees which of the two happened when they switch.
- Drivers who signed up before this version, or were added by an admin, are not linked to a child and stay with their team as before.

### Added
- **Driver sign-up asks for an email address**, and the driver gets an email: when they sign up (the days they committed to), when their child's move takes them to a new team, and when their child's move means they are no longer driving that day. If an email cannot be sent, that is recorded in the log rather than passing silently.
- **Drivers can take themselves off a day.** On the driver sign-up page, *Already driving? Manage your days* &rarr; their own name and phone number &rarr; their driving days, each with a Remove button. It checks the day really is theirs before removing it.

### Fixed
- **Switching teams could report success and not move you.** Each person can have only one row per team per day, including cancelled ones, so switching back to a team you had once left failed at the database &mdash; and nothing checked. It now reuses that row, and a failed move is reported as a failure.

## [3.72.0] - 2026-09-20

### Fixed
- **Switching teams asked you to type the team name, and a typo made a whole new team.** *Switch to Different Team* was a plain text box wired straight into get-or-create: type &ldquo;Team Bajas&rdquo; instead of &ldquo;Team Baja&rdquo; and it did not warn you, it quietly stood up a second team with you alone on it &mdash; which splits a delivery run in half. It now uses the same pick-from-the-list box as the sign-up page, and unlike sign-up it will not create: you can only move to a team that already exists this season.
- **Switching could put you on the same day twice.** Signing up refuses to put one person on the same sale day twice; switching never checked, so moving onto a team you already had that day left two live registrations for one sale &mdash; two roster entries and two places to look for your orders. Switching now refuses it the same way.
- **Switching did not tell the team roster you had moved.** It changed the sale-day registration but never the persistent roster behind the admin Teams screen, so that screen still had you on the old team. Both are updated now.
- A team id from a previous season can no longer be switched onto a current sale day.

## [3.71.0] - 2026-09-20

### Changed
- **The driver on a sale day is no longer something a seller types in.** The Details panel used to hold a free-text box where anyone could write a note about the driver, which meant the name shown was whatever the last person typed &mdash; or a note that was not a name at all. It now reads the real driver sign-ups: **Driver assigned** with the parent's name when one has registered for that team and date, or **Driver missing** with the sign-up link and a note that the parent will need the seller's name and phone number to find the team. Nothing to type, and nothing to get wrong.

## [3.70.0] - 2026-09-11

### Added
- **A text when a customer replies.** Switch on *Text me when a customer replies* under Text Messages and every reply is forwarded to the subsales admin number &mdash; who it is from, their number, and the first line of what they said. Off by default.
- The number it goes to is the **admin phone from Season Setup**, so it moves with the season when the job changes hands. Nobody needs an account with the phone company to point it at this year's organiser.

## [3.69.0] - 2026-09-09

### Fixed
- **&ldquo;Use my location&rdquo; would fill in a house it could not really tell you were at.** It picked the nearest address it knew about with no limit on how far away that was, so out of range of the loaded map data, or on a weak signal, it filled the box with something confidently wrong &mdash; and a wrong address that looks right is worse than none, because nobody notices until a driver cannot find the house. It now fills the box only when the nearest known address is within about 350 feet, and says it cannot tell otherwise. Checked against the real address data: houses here sit about 100 feet apart typically, and 99.3% have a neighbour inside that limit, so a genuine match is not turned away.

## [3.68.2] - 2026-09-09

### Removed
- **An unused web address that gave out members' phone numbers and email addresses.** Anyone who knew a name could ask for it and get that person's contact details back, without logging in. Nothing in the sign-up pages or the app used it &mdash; they all use a different lookup that returns only a name. It has been switched off.

## [3.68.1] - 2026-09-09

### Fixed
- **The sign-up page suggested every name on file, not this season's.** Typing two letters offered last season's sellers alongside this year's, so a child could pick a name that cannot sign up. It now offers only the roster for the season that is running.

## [3.68.0] - 2026-09-09

### Changed
- **Unit / Floor / Apt is no longer tacked onto the end of the delivery address.** It was being appended after the country, which left addresses reading &ldquo;&hellip;Southington, CT, USA 10&rdquo;. It is now kept as its own field and shown next to the address wherever a person reads one, so what gets matched for delivery is exactly the address the map returned.
- **&ldquo;USA&rdquo; is no longer shown to customers.** It is still stored &mdash; every address is filed against it and changing that would split the records for a house between old orders and new &mdash; but a customer in Southington does not need telling which country their subs are coming to.
- **The Unit box now says what it is for**: &ldquo;Apt 3B, Unit 12 &mdash; only if there is one&rdquo;. It previously read as a required box sitting under the address, and people filled it with a house number, the word &ldquo;none&rdquo;, and in one case &ldquo;early&rdquo;, which then became part of the delivery address.

### Fixed
- **Addresses were read wrongly when anything followed the country.** The town ended up recorded as &ldquo;USA&rdquo;. Deliveries were never affected &mdash; those are matched on house number and street &mdash; but reports and the address review queue were. Thirteen affected orders have been tidied; a backup was taken first.

## [3.67.2] - 2026-09-09

### Fixed
- **The &ldquo;paid by card&rdquo; message appeared twice on an order being edited** &mdash; once in the notice over the subs, and again as a greyed line half-hidden behind it. Only the notice shows now.

## [3.67.1] - 2026-09-09

### Fixed
- **Correcting the address on a card-paid order was refused with &ldquo;please select a payment method&rdquo;.** The payment was made at the door and is not being chosen again, but opening such an order left all three payment buttons blank, and saving then insisted one be picked &mdash; buttons that are deliberately locked. An order already paid by card now shows as Digital and keeps that when saved.
- **The message asking for a payment method only offered Cash or Check**, though Digital has been an option since card payments were added. It now names all three.

## [3.67.0] - 2026-09-09

### Fixed
- **A card-paid order could still have its subs and donation changed, however many controls were disabled.** The product rows are rebuilt every time the form redraws, and each rebuild handed back fresh, working buttons &mdash; so the lock was undone seconds after it was applied. The subs and donation are now covered by a notice that sits over them, which a redraw underneath cannot undo, and the lock is re-applied every time those rows are rebuilt. The notice says plainly that a charged order can&rsquo;t be changed and gives the administrator&rsquo;s number to call.

## [3.66.2] - 2026-09-09

### Fixed
- **A card-paid order could still have its subs changed, because only the typed quantity box was locked and not the + and &minus; buttons** &mdash; which is how anyone actually changes a quantity on a phone. The payment buttons were live too, so an order paid by card could be switched to Cash. Everything that decides what the customer was charged is now locked together: quantities, the plus and minus buttons, the donation, the check number and the payment buttons.
- **The site wrote every app request's headers to the server log.** Left-over debugging, on every order sync and every start-up. Removed.

### Note
On an order already paid by card, a seller or driver can still correct the **customer's name, address and delivery notes** &mdash; nothing there changes what was charged. Changing the subs, the donation or the payment method needs an administrator, who can void and refund.

## [3.66.1] - 2026-09-09

### Fixed
- **Opening an order to edit it popped the address suggestions open over an address that was already filled in.** Filling the field in was being treated as though somebody had typed in it &mdash; which also quietly relabelled a picked address as hand-typed, just for being looked at.
- **There was no way out of an edit except saving it.** The only other button said <em>Clear Form</em>, which on somebody else's order reads like it might delete something. There is now a <strong>Cancel edit</strong> button that leaves the order exactly as it was; a driver goes back to their money screen, a seller to an empty form.

## [3.66.0] - 2026-09-09

### Fixed
- **An order already paid for by card could still be edited.** Cards are charged at the door, so changing what was bought afterwards means the customer paid for something they did not get. There was a rule against it, on the app and on the server, but both looked for a payment reference the app had never actually been sending &mdash; so the rule had never once applied to a real order. Anybody who could open a paid order, seller or driver, could change it. Now the payment method itself is the proof, so the protection works on orders taken before this fix as well. Delivery details on a paid order stay editable, because nothing about them costs anybody money.
- **A card payment was never linked to the order it paid for.** The reference tying the two together was left out of what the app sent, so the payment record and the order sat unconnected. It is now sent and stored.

### Added
- **Order history says what the person was, not just who they were.** Each entry is now tagged **Admin**, **Driver** or **Seller**, decided when the edit happens rather than looked up later &mdash; driving belongs to a team and a season, so somebody who drove on the day may be an ordinary seller by the time anyone reads the history back. Existing history has been filled in.

## [3.65.0] - 2026-09-09

### Changed
- **The Edit Order dialog opens from a conversation, in place.** Answering "I need to change my order" used to start by leaving the conversation for the Orders screen. The same dialog now opens over the conversation, and saving refreshes the order beside it. It is genuinely the same dialog, moved into one shared file rather than copied, so the two screens cannot drift apart.

### Fixed
- **"Individual" was cut off under the switch in the Edit Order dialog.** The control reserves a fixed space for the label on its left, sized for a short word like "Team"; this dialog puts "Individual" there. The dialog now sizes that space to the word, without changing the switches on the dashboard that were already correct.

## [3.64.0] - 2026-09-09

### Changed
- **Text Messages now lists conversations, not individual messages.** One row per person - their name, number, latest message, when it happened and how many of theirs are still waiting. A list of separate messages made one customer writing three times look like three jobs.
- **The list is ordered by who has been waiting longest.** Conversations with unread messages come first, oldest unread at the top, so the customer nobody has got to yet is not buried under the ones already being handled.
- **Opening a conversation marks it read.** There is no "mark read" button any more - if you are looking at the thread, you have read it, and messages arriving while it is open are read as they appear.

### Added
- **Everything updates by itself.** New messages appear in an open conversation without touching the page, the conversation list re-orders as replies come in, and the unread counts in the admin bar and on the dashboard follow along. A conversation you have scrolled up to re-read is not yanked back to the bottom, and a background tab stops polling until you return to it.

## [3.63.1] - 2026-09-09

### Changed
- **The receipt page now asks customers to reply to the text**, rather than giving them a phone number and an email address. A reply lands against the order, so whoever answers can see what was ordered and where it is going, and the question and answer stay with it. Sending the customer to a phone number instead reached somebody with none of that in front of them and left no record. The reference code and the note about how long the link lasts are gone too - neither told the customer anything they needed.

## [3.63.0] - 2026-09-09

### Added
- **Order receipts are now a link to a page, not a wall of text.** The confirmation text used to spell out every item and the total, which made it two texts and grew with the order &mdash; a ten-product order would have run to four or five, each one billed. It now sends a short link to a receipt page showing the items, the total, where it is going and what was paid, so the text costs the same whatever was ordered. The page deliberately does not name the student who took the order.
- **A setting for how long a receipt link works**, in days from when the order was taken, under Text Messages. Long enough to cover delivery and questions afterwards, not forever. An expired link says so politely rather than breaking.
- **A setting for a short web address for receipt links.** A text is charged per 160 characters, so a shorter address can be the difference between one text and two. Public link shorteners such as bit.ly are blocked by the phone networks, so this must be an address you control &mdash; the settings page says so.

### Fixed
- **The site was writing two lines to the server log on every single page view.** Leftover debugging, now removed.

## [3.62.0] - 2026-09-09

### Fixed
- **Sending a reply left you looking at a blank page.** The message went out perfectly; the screen did not survive it. Sending is now handled before the page starts drawing, so you land back on the conversation with a confirmation.

### Added
- **New messages announce themselves while you are reading.** The conversation checks every fifteen seconds and shows a "New message" notice when the customer writes back, instead of sitting there looking finished. It also opens scrolled to the newest message rather than the oldest.
- **The order panel now shows what has happened to the order** - created, edited, deleted or restored, by whom and when, with the reason where one was given. Somebody answering "I need to change my order" can see whether it has already been changed before they reply.
- **An Edit button on the order panel** opens the same edit dialog used on the Orders screen, on that exact order.

### Changed
- The order panel lists the phone number, the items one per line and the order total, and no longer sends you to an unfiltered Orders page when you click through.

## [3.61.0] - 2026-09-09

### Added
- **You can now reply to a customer from the conversation.** A reply box sits under each thread. It is hidden entirely when the customer has replied STOP, showing the date they opted out and their number to call instead. A live character count warns when a reply crosses into a second text, and the message is sent as you press the button rather than waiting for the next queue run.
- **The unread count on the dashboard now updates on its own**, on the same half-minute beat as the active-user count, and keeps the admin-bar badge in step with it. A count that only moved when you reloaded the page told you nobody had replied when somebody had.

### Changed
- **The conversation screen is now two columns** - the messages take two thirds on the left, the order sits in a panel on the right that stays put as the conversation scrolls, so the address and items remain visible while you type a reply. It stacks back to one column on a narrow screen.

### Fixed
- **A second reply about the same order was thrown away without a word.** A uniqueness rule meant to stop a duplicate receipt also allowed only one message per order per type in each direction, so a customer's follow-up, or a second reply back to them, was silently discarded. Worse, the rule was written into the table definition, so removing it by hand was undone the next time the plugin checked its own database structure. It is out of the definition and out of the table, and receipt duplication is prevented in the code that queues messages instead.

## [3.60.1] - 2026-09-09

### Fixed
- **Receipts no longer name two different organisations.** The app's own name was being stuck on the front of every text whenever the message did not already contain that exact wording - so a receipt written to say "Southington BKMB" went out reading "Southington Subsales: Thanks... Southington BKMB has your order", which is confusing to a customer and does not match the sample messages filed for the messaging campaign. What a text says is now entirely down to the message template; use the {org} placeholder in it if you want the name included.

## [3.60.0] - 2026-09-09

### Added
- **Customers can now reply to their receipt and reach somebody.** Until now a reply went nowhere at all - it sat unread in the phone company's console while the receipt itself invited one. Replies are now saved against the order they belong to, matched by the customer's number, and there is a **Text Messages** screen listing them newest first. Opening one shows the order it concerns - customer, address, items, delivery notes, who took it - above the whole conversation with that customer, sent and received together.
- **Unread replies are visible without going to look for them.** A count appears in the admin bar on every page and as a chip on the dashboard, both linking straight to the messages screen, and both showing red only while something is actually unread.
- **A customer who replies STOP is recorded as opted out**, and one who replies START is recorded as opted back in. The phone company already acts on these words before we see them; this keeps our own records honest so nobody is shown as contactable when they are not.

Replies cannot be answered from the screen yet - the messages screen shows the customer's number to call back.

## [3.59.1] - 2026-09-09

### Changed
- **Receipts go out twice as often.** The queue was emptied once a minute, so a customer waited an average of half a minute - and sometimes a full one - for the text the seller had just told them to expect. It now runs every thirty seconds. Sending the moment the order is taken would be faster still, but it would make a seller's order depend on the text service being reachable, and a customer at the door is better served by a receipt that is slightly late than by a seller stuck waiting.

## [3.59.0] - 2026-09-09

### Added
- **The digital payment screen now tells the buyer about the fee before they pay.** When a convenience fee applies, the QR screen states the amount being added and the total to pay, in bold, right under the code the buyer is about to scan. It appears only when there is a fee to declare.

### Fixed
- **Square stopped telling the site when a payment went through.** Confirmations were arriving only because the site was checking Square repeatedly, not because Square was notifying it - a signing key left over from an older setup meant every notification was rejected as unverified. The key has been replaced and notifications verify correctly again. Payments were completing throughout; only the notification path was broken.

## [3.58.0] - 2026-09-09

### Added
- **The convenience fee can now recover the flat part of a card charge, not just the percentage.** Card processing costs a percentage of the total *and* a fixed amount per transaction, so a percentage-only fee left the club paying the flat part out of its own takings on every single order - about 30&cent; each time, which hurts most on the smallest orders. Both halves are now settings, and the settings page says plainly that the fee is worked out on the whole amount charged, donations included, because that is what the card company charges on.

### Changed
- **Text message records: a customer can now reply more than once.** The rule preventing a duplicate receipt also, accidentally, allowed only one inbound message per order - a customer's second reply collided with their first and was discarded without any error. The one-receipt-per-order rule now applies only to messages going out, and a message arriving twice because of a delivery retry is stored once.

## [3.57.0] - 2026-09-09

### Fixed
- **A seller's own orders could go missing from their end-of-day tally while they were offline.** The app worked out who the seller was from the Team/Individual setting rather than from how they had signed in, so on a site running Team sales with the newer login it looked for a sign-in it would never find and saved the order with no seller on it. Orders already sent to the server were still counted, because the server knew who sent them; orders still waiting on the phone were not, and quietly dropped out of the tally at exactly the moment it mattered. Identity now follows how the person signed in.
- **A new order's address was not written to the address column, so it could never reach the address review queue.** Editing an order filled the column in; creating one never did. The column and its lookup hash are now written when the order is created, and the hash is kept in step when an address is later edited instead of continuing to point at the old address.

### Added
- **Orders now record how the address was entered** - picked from the suggestions, filled in from the seller's location, or typed by hand. The field for this has existed since the address work but nothing ever filled it in, so every order read "unknown" and a confirmed address looked no different from a typed guess. Editing an address by hand after picking it counts as typed, which is the honest answer.

## [3.56.2] - 2026-09-09

### Removed
- **191 lines of a dead, half-commented-out copy of the login code.** An unclosed comment marker meant a whole superseded login handler sat inside a comment while still reading as live code to anyone searching the file. A fix was once applied to that copy and did nothing, because the working code lives elsewhere. Verified removed without touching anything that runs: the file's executable content is byte-identical before and after.

## [3.56.1] - 2026-09-09

### Fixed
- **Customers who agreed to be texted were recorded as having refused.** The order form's text-message tick was saved on the phone but left out of the order sent to the server, so every order arrived looking as though consent had never been given and every receipt was skipped. No customer who ticked that box could have received a text. The tick is now sent with the order.

## [3.56.0] - 2026-09-09

### Fixed
- **The Users tab could call a child a driver, and saving an edit to a real driver quietly demoted them.** Each person carried a single "role" that was written once and never expired, so a child who drove for one sale day was still labelled a driver every season afterwards. Worse, the edit form only offered Member, Manager and Admin — a real driver matched none of them, so the form showed "Member" already selected, and correcting that person's phone number or email silently rewrote them to Member on save. Nothing anywhere in the app ever acted on that label, so no driver lost access because of it, but the tab was telling admins something that was not true.

### Changed
- **The Users tab now says what each person is doing this season.** The column reads Driver, Seller, "Driver + seller", or a dash for someone with no sign-up this season, worked out from how they actually signed up for the current season's teams rather than from a label set in a previous year. It changes on its own when someone signs up differently next season.

### Removed
- **The Role dropdown is gone from the Add/Edit User form.** It offered three choices that nothing in the app has ever used and that could only make the tab wrong, and it was the way a real driver got demoted. Nothing writes the stored role any more; the existing values are left alone.

## [3.55.0] - 2026-09-09

### Fixed
- **The end-of-day tally overstated a seller's takings by exactly the donations they collected.** A donation is part of the order it was given with, so an order of $40 of subs plus a $40 donation is a single $80 check. The tally counted that $80 under Check and then added the $40 again on its own line, so a real day of $175 read as $230 — and a seller handing in the correct money looked short. The tally now shows what was sold and what was given, adds them once, and lists cash, check and digital underneath as the breakdown of how that total arrived. It matches the Orders screen, which has always totalled it this way.
- **An order could be counted twice in the tally, permanently.** Orders held on the phone and orders already on the server were added together without checking for the same order in both lists. An order that sent successfully but whose local copy failed to delete stayed in both, and every figure counted it twice on every open of the tally, for the rest of the sale day. Orders are now matched by their id and counted once.
- **An order with no payment method disappeared from the tally's total.** It contributed its subs and its donation, then fell through cash, check and digital and was silently left out of Total Sales. Every order now counts toward the total, and one with no payment method recorded appears on its own row so it can be asked about before the money is handed in.

### Changed
- **The Orders page's Team member list showed everyone on file — 91 people, drivers and every past season included.** It now lists only sellers, only for the season being viewed, and follows the season selector. A driver who never sold is not a choice at all; "All seasons" still shows everyone who ever sold. Sellers are identified per season by how they signed up, not by the role stored against the person — that role does not reset between seasons, so a child who drove one year and sells the next was still reading as a driver.

### Added
- `tools/check-order-totals.php`, a WP-CLI-only check that asserts the Orders totals hold together: payment methods never exceed the total, donations are never added on top of it, and the rows on screen add up to the footer.

## [3.16.0] through [3.54.0] - not recorded

These releases were shipped without changelog entries. The work is in the git
history; it was not written up here. Entries resume above, at 3.55.0.

## [3.15.0] - 2026-08-28

### Added
- **Groundwork for accurate address matching.** Street names are now understood in one canonical form, so "Steeplechase Dr", "Steeple Chase Drive" and the parcel data's "STEEPLE CHASE DR" are recognised as the same street — as are "W Ridge"/"West Ridge", "Mt Vernon"/"Mount Vernon" and "Winding Ridge"/"WINDING RDG". A shared resolver decides where each order actually gets delivered, preferring a matched address, falling back to the GPS the seller's phone recorded at the door, and saying plainly when it can do neither.

Nothing uses this yet — the Address Coverage Report is being rebuilt on top of it.

## [3.14.1] - 2026-08-28

### Fixed
- **Sellers' phones kept running the previous version of the app for one extra session after an update.** App files were cached with no version attached, and the cache only refreshed when a developer remembered to hand-edit a line in the offline worker — so a device served yesterday's app against today's server, then quietly swapped it in on the next load. Every app file and the offline worker itself now carry the release version, so an update takes effect on the first load and the old copy is discarded.

## [3.14.0] - 2026-08-28

### Security
- **A seller's login could read every team's orders.** The app checked that whoever was calling was a valid team member, but never checked *which* team — so a single child's credentials (or one leaked team code) returned all 1,640 orders across all 22 teams, each with the customer's name, phone number and home address. Sellers are now restricted to their own team's orders, and an individual seller to their own. Found by adversarial testing before any real exposure.
- **A seller could edit or delete another team's orders.** Neither editing nor deleting checked who the order belonged to. Both now refuse and log the attempt.
- **The lock on card-paid orders could be worked around.** Saving an order replaced the whole record with whatever the app sent, so a save that quietly left out the payment link erased it — and the next save was no longer locked. Payment links and other server-owned fields are now preserved regardless of what is sent.

## [3.13.1] - 2026-08-28

### Security
- **Creating and deleting sale days was open to any logged-in WordPress user**, including a Subscriber. Both now require full administrator rights.
- **Refunds, tally, un-tally, order history and order restore were open to Contributors and above.** These move money and expose order history; they now require full administrator rights, matching the Orders screen that drives them.
- **The "admin" exemption on order editing only checked whether someone was logged in**, so a low-privilege WordPress account would have bypassed the lock protecting card-paid orders. It now checks for administrator rights.
- **A team's full money tally, including every seller's name, was readable by Contributors and above.** Now administrators only.

### Fixed
- **A sale day could be created with an impossible date** (e.g. 30 February), which was stored as a blank date while the app reported success. Dates are now validated.
- **Tally and un-tally now respect the season**, so an order from a previous season can no longer be reconciled from this season's screen.
- **A phone number entered as 1-860-555-1234 is now accepted** instead of being rejected for having eleven digits.

## [3.13.0] - 2026-08-28

### Fixed
- **The Cancel & Refund button never appeared.** It checked fields that only exist on the orders *list*, not on the single order the edit screen loads, so it was hidden on every order including card-paid ones. It now reads whether a payment was actually captured from our own payment records — and stays hidden on an order that has already been refunded.
- **Switching an order to Individual and back to Team lost the team.** The team was cleared on the way out and never restored, so an accidental tap left the order unassigned on save. The previous team is now remembered and put back.
- **Opening the edit screen repeatedly stacked up duplicate event handlers** — the code that was meant to remove the old one could never match it.

### Changed
- **Tidied the Edit Order form.** It was using WordPress's full-page table styling inside a 700px dialog, which produced very wide fields and large gaps, and the products block was wrapped in a heavy blue outline. Labels and fields are now sized for the dialog, quantity boxes are small, and the products group is a quiet panel.

## [3.12.2] - 2026-08-28

### Fixed
- **A refund could be issued twice.** Square's refund reference is about 73 characters and the column storing it only held 64, so recording the refund failed — the money went back to the customer but the order still looked unrefunded, and the guard against refunding again never engaged. Caught in sandbox testing before any real card was involved. The column now holds the full reference, and if recording a refund ever fails again the admin is told plainly that the card *was* refunded and not to retry.

## [3.12.1] - 2026-08-28

### Fixed
- **The refund bookkeeping columns actually get created now.** The digital-payments table is only built when it's missing, so WordPress's schema updater never revisits it — any column added after the table first appeared was silently skipped. Added an explicit migration, which also widens the status field to accept "refunded" (without that, MySQL would have quietly stored a blank status instead).

## [3.12.0] - 2026-08-28

### Added
- **Cancel & Refund, on the admin order edit screen.** Card-paid orders can now be rolled back — the card is refunded in full and the order is cancelled. It appears only for orders with a captured card payment, only for admins, and it is the single rollback path for a digital order.
- **It asks twice, on purpose.** The confirmation states plainly that a cash refund is preferred, and shows what the card refund will cost the band in Square fees for that specific order. A written reason is then required and recorded in the order's history.

## [3.11.2] - 2026-08-28

### Fixed
- **The suggested `{adminphone}` wording is now a single sentence** (`Call {adminphone} with any questions.`). Phrased as two sentences it left "Questions?" stranded when no number was set, since only the sentence holding the token gets dropped. The Text Messages tab now spells out that rule.

## [3.11.1] - 2026-08-28

### Fixed
- **A receipt using `{adminphone}` no longer reads "Questions? Call ." when no number has been set.** The whole sentence carrying the token is dropped instead, so the message stays clean until an admin fills the number in.

## [3.11.0] - 2026-08-28

### Added
- **Season setup now asks who customers should call.** A new step 7 collects the subsales admin's phone number, which changes year to year as the chair rotates. It's stored per season alongside the rest of the setup.
- **The step shows you where that number ends up**, live as you type it: the actual text receipt a customer would receive (with its real character and segment count), and a mock-up of what a seller sees when they try to change an order that was paid by card.
- **New `{adminphone}` template token** for the receipt, documented on the Text Messages settings tab along with a note that it adds roughly 12 characters — enough to push a large order onto a second segment.
- **The seller's locked-order message now names the number** when one is set: "…please ask the customer to call the subsales administrator at 860-418-7663." It falls back to the generic wording when no number has been entered.

## [3.10.0] - 2026-08-28

### Added
- **Orders paid by card can no longer have their contents changed by a seller.** All money is settled on sales day, so if what was bought changes after the card is charged there is no later step that could absorb the difference. Sellers can still correct the address, phone number and notes — that's the point of the text receipt — but the items, donation and payment method are fixed. Admins can still change anything. Cash and check orders are unaffected.
- The order form now explains this rather than just refusing: *"This order was paid by card, so the items can't be changed here. Please ask the customer to contact the subsales administrator."*

### Fixed
- **Captured payments are now linked to the order they paid for.** `finalized_order_id` has existed since digital payments were added but was never written, so nothing connected a Square payment to its order — which both the edit lock and any future refund need.

## [3.9.0] - 2026-08-28

### Security
- **Names containing a quote mark could break out of the surrounding HTML in the app.** `escapeHtml()` was defined twice in `pwa/app.js`; the second definition silently replaced the first for the whole file and did not escape quote characters, while several callers place its output inside HTML attributes — one of them a team member's name. The safe version is now the only one.

### Removed
- **~3,200 further lines of dead code.** 37 functions that nothing called — including a 1,016-line duplicate of the Orders page and a 601-line duplicate of the main dashboard, both superseded years ago — plus 12 one-line wrappers left over from the move to classes. Each was checked for hook registrations and dynamic calls before removal.
- **Duplicate implementations consolidated.** The points report existed twice: the on-screen version used one, the CSV export the other, which is why their totals could differ. Both now use the same code. The QR code helpers existed twice as well; the unused copies are gone.

## [3.8.0] - 2026-08-28

### Removed
- **Backup & Restore is gone entirely** — the feature, its settings tab, the import modal, and both class files. It predated seasons and would have merged this year's teams into last year's on any restore. A replacement will be built properly later.
- **~1,400 lines of dead code**: a 987-line duplicate of the Settings page that nothing rendered, and five signup handlers left orphaned when v3.7.0 removed their duplicate routes.

### Fixed
- **Sale days can be created and deleted again.** Creating one wrote to columns that don't exist (`name`/`date` rather than `campaign_name`/`campaign_date`), so it failed silently while still reporting success. Deleting one wrote a status value that isn't valid for the column, so the day stayed visible. Both now go through the same code the rest of the plugin uses, and deleting refuses when signups or orders still depend on the day.
- **The mini-registration page finds registrations again** — it looks them up with `GET`, but only `POST` was ever registered, so it always said "No registrations found."
- **Team lists no longer span every season.** `get_teams()` accepted a status filter and silently ignored it, returning every team of every season and status.
- **The calendar can no longer reactivate a retired season's sale day.** Looking a date up ignored the season, so toggling a date that exists in a prior season silently revived it while the calendar still showed the date as empty.
- **A missing current-season setting is now self-healing.** When it was lost, some screens showed every season's data and others showed none, and new orders were stamped with no season at all — orphaning them permanently. All 36 read sites now go through one accessor that falls back to the newest season and repairs the setting.
- **"Dismissed" addresses stopped disappearing on upgrade.** The status column's definition was missing that value, so every version bump reset those rows to blank before the migration re-added the value — hiding the loss.

## [3.7.0] - 2026-08-28

### Fixed
- **Kids' signup buttons worked again, and the roster gate is back in force.** Five endpoints were registered twice — once in `class-rest-api.php` and once in `class-signups.php`. WordPress keeps whichever registers first, which was the older pre-seasons version, so the season-aware handlers never ran. The signup page's Change Team and Remove Registration buttons 404'd because the page reads `signup_id` and only the newer handler returns it. More seriously, the live signup endpoint created a member for any unknown phone number instead of rejecting it — the roster pre-load requirement was not actually being enforced. Removed the duplicate registrations so the correct handlers take over.
- **Two endpoints that would have crashed if anything reached them** (`DELETE`/`PUT /signup/{id}`) pointed at callbacks that were never written. Removed.
- **A returning child was offered every team they had ever been on.** Team membership is deliberately kept across seasons, but the login screen never filtered it by season, so picking last year's team wrote orders against a retired team that then vanished from team reports.
- **"Change team" reattached to last season's team of the same name**, and any team it created was stamped with no season — which meant starting a new season never retired it, so it stayed in the picker permanently. Now uses the same season-aware team resolver as the rest of the signup flow.
- **"My registrations" listed every season's signups**, not just this year's.
- **Points Report totals now match between the screen and the CSV export.** Neither was season-scoped, and the two were read at different moments, so they disagreed. The report also seeded a row per member per season, inflating team member counts.

## [3.6.0] - 2026-08-27

### Added
- **The saved address now shows under the order ID on the Orders page.** Sorted by entry time, a street run that reads 191, 203, 207 Wild St and then jumps to 181 Franklin Rd before returning to 213 Wild St makes the mis-recorded address obvious at a glance — which is what the reconciliation queue was always meant to catch.
- **A totals line for every order matching your filter**, not just the 100 on screen. The two biggest days last season were 710 and 540 orders, so reconciling a day previously meant adding up eight page subtotals by hand. Cash, check, digital, donations, product counts and the grand total are now shown for the whole filtered set.
- **"Return Selected to Untallied".** Tallying was one-way with no reversal anywhere in the system, so a batch checked off in error — or checked off before the cash actually arrived — could only be undone with a manual database edit. Reversals are written to order history alongside the original tally.
- **A season selector on the Orders page**, defaulting to the current season.

### Fixed
- **The Orders page ignored seasons entirely.** Nothing scoped it, so once a second season starts, "Untallied Only" would have mixed this season's orders with last season's leftovers and let you tally across both at once. It now defaults to the current season, with "All seasons" available deliberately rather than by accident.

## [3.5.0] - 2026-08-27

### Added
- **The order form now shows customers why we're asking for their number.** A short notice sits under the phone field: "We'll text you a receipt and delivery updates. Reply STOP anytime." This is the consent disclosure carriers require for text messaging, and the wording shown is the wording stored against the customer record. It hides automatically in Anonymous Donation mode, where no receipt is ever sent.

### Fixed
- **Text receipts would never have sent when using a Twilio Messaging Service.** The sending worker required at least one individual phone number to be listed, and reported "not configured" if the box was empty — which is exactly the setup A2P 10DLC registration pushes you toward. It silently sent nothing, with no error to explain why. A Messaging Service is now recognised as a valid sender on its own.
- **Crash when sending with no individual numbers configured.** Picking a sender divided by the number of configured numbers, which threw a fatal `DivisionByZero` when that list was empty. With a Messaging Service in play, Twilio now picks the sender (and Sticky Sender keeps a returning customer on the same number).

## [3.4.0] - 2026-08-27

### Fixed
- **The order form stopped nagging about the phone field.** Tapping into Phone and then going back to fix the address popped an error, even with nothing typed — so moving between fields, which sellers do constantly, kept throwing warnings. It now only warns about a **half-typed** number, where the warning actually helps. A phone number is still required to save the order; that hasn't changed.

### Added
- **Text message groundwork (not switched on).** The plumbing for text receipts is now in place: a Text Messages tab in Settings for your Twilio details, an editable receipt message with a live preview, and the behind-the-scenes machinery to send them. **Nothing sends yet** — the master switch is off, and the remaining pieces (handling replies and STOP, and the "check my address" link) are still to come. Safe to install; nothing changes for sellers or customers.
- **Donations are now recorded as donations.** When a seller uses the donation button, the order is marked as such. Previously a donation looked identical to a sale where the customer wouldn't give their phone number — both just had a placeholder number. Keeping them apart means "how many people declined to give a number" becomes an answerable question, and it stops donations from ever generating a pointless text.

## [3.3.0] - 2026-08-26

### Fixed — orders could be silently lost
- **Two children saving an order in the same instant could wipe one of the sales.** Every order got an id built from the clock alone, so two phones saving in the same millisecond produced the same id. The server saw the second one as a repeat of the first, said "already saved", and the app then deleted it from the child's phone. No error appeared anywhere — the sale simply vanished. Looking at last season's real orders, the closest two landed **3 milliseconds apart**, with 38 pairs inside the same second. Order ids now include a per-phone marker, so two phones can't collide at all.
- **One rejected order no longer blocks every order behind it.** If the server refused a single order, syncing stopped dead there — and did so again on every retry, so the rest never went up. Now a rejected order is set aside and reported at the end while everything else sends; if the phone simply has no signal, syncing pauses with one clear message instead of an alert per order. Nothing is ever deleted from the phone until the server confirms it.

### Added
- **"Set Up Season" walkthrough** (Settings → Set Up Season). One button opens a step-by-step guide covering everything a new season needs — naming the season, picking the sale days, updating the roster, checking pricing, confirming team vs individual mode, refreshing addresses, and opening sales. Each step shows where things currently stand, so it's just as useful mid-season to check nothing was missed. Sale days are picked with a simple date picker and list.

### Fixed — seasons
- **Sale days weren't really tied to a season.** Dates created from the calendar were filed under no season at all, every season's dates showed in the list forever, and a given date could only ever exist once across all years. All three are fixed, and the seller app no longer shows last season's sale days to children.
- **A fix that had quietly undone itself.** Team names were supposed to be reusable in a new season; a WordPress schema step kept restoring the old restriction behind the scenes. Both that and the equivalent for sale days are now repaired properly.
- **The "Needs Review" address list now clears itself.** Addresses sorted out by adding a missing ZIP code and re-ingesting stayed on the list as though still outstanding — 153 of them. They're now retired automatically after an ingest and hourly.
- **Deleting a sale day gives the real reason.** It previously only checked for sign-ups, ignored driver assignments and card payments, and always said "cannot delete — signups" whatever the actual cause.

### Changed
- **Menu trimmed from 10 items to 8.** Campaign Dates moved under Seasons as a "Sales Days" tab, and App Sessions moved under Logs. Nothing was removed — both are one click from where they were.

## [3.2.1] - 2026-08-26

### Fixed
- **New database tables are now created when the plugin updates, not only when it's activated.** WordPress doesn't run a plugin's activation step during an update, so the "Needs Review" table added in 3.2.0 was never created on sites that updated normally. The first ingestion then reported addresses as sent to the review list when they had actually been discarded. The schema check now runs automatically after any version change, and this applies to every future update too.
- **The ingestion summary no longer counts addresses it failed to save.** It counts only what actually landed and reports a clear error for the rest, instead of quietly overstating what was filed.

## [3.2.0] - 2026-08-26

### The address book was rebuilt from scratch

Getting addresses into this plugin used to mean hunting down GIS shapefiles on a town website, uploading them, and hoping. Three separate half-finished import systems had accumulated, plus a nightly job that asked an admin to approve addresses one at a time (which stalled after about a month of real use). Now an admin just types the ZIP codes they're selling in and presses one button.

### Added
- **Automatic address ingestion from Connecticut state parcel data.** Type your ZIP codes, press "Ingest Addresses," and the plugin pulls every property address for your town straight from Connecticut's official statewide parcel service - free, no account, no downloads, no GIS knowledge. Re-run it any time; each ZIP's addresses are replaced with a fresh copy.
- **A "Needs Review" list** for the small number of addresses the automatic process can't place confidently, plus addresses sellers typed that aren't on file. Nothing is blocked by this list - it's a to-do list you work through whenever it suits you, not an alarm. Each row can be fixed, looked up, or ignored.
- **A rebuilt "Order Entry Distance" report** that actually flags problems instead of just listing numbers. It now catches the case that matters: the phone's GPS was *accurate* and the seller was still two miles from the address they typed - which usually means they picked the wrong street. It also flags addresses that share a house number and street name but differ only by suffix (Southington really does have a Pine St and a Pine Dr, ~2 miles apart), and shows which one the phone was actually next to.

### Fixed
- **Whole streets were being filed under the wrong ZIP code.** All ~130 addresses on Buckland St were stored as 06489 when they're really 06479 - every single one wrong. The old code never actually tested whether a point fell inside a ZIP code's boundary; it compared against a rectangle drawn around it, and neighbouring ZIP rectangles overlap. Worse, when its cached boundary data was in the wrong format it silently assigned *every* address in a batch to whichever ZIP happened to be listed first. A separate bug did the same thing from another direction, defaulting to "the first ZIP in your settings" whenever a lookup failed. ZIP codes are now decided by a real inside-the-boundary test, and an address that can't be placed confidently goes to the review list instead of being quietly mislabelled - it will never silently guess again.
- **Address autocomplete now works the way sellers actually type.** Typing "196 Pondvi" found nothing, because the search demanded your text appear exactly as one continuous chunk. It now matches on the house number first, then the street, and no longer cares whether you type the right ending (St/Dr/Ave), get the spacing right, or make a small typo - "196 pond view" finds "196 Pond View Dr". The correct, fully spelled address always comes from the database.
- Suggestions appear instantly and are *then* reordered if GPS arrives, so a seller at a door never waits on a location fix.
- Multi-unit buildings no longer flood the suggestions with one entry per unit; they appear once, and the unit goes in the existing Unit/Apt/Floor box.

### Removed
- The shapefile uploader, the Census boundary downloader, the OpenStreetMap matcher (which had processed 7 addresses out of 18,193), the OpenAddresses.io importer, the CSV upload that only ever answered "Coming in Phase 8!", the nightly validation job and its approve-one-at-a-time screen, and an unreachable duplicate GPS report. About 2,000 lines of dead or actively harmful code, including a second address-file generator that wrote a subtly different format to the same filename as the real one.

## [3.1.1] - 2026-08-26

### Fixed
- **"Use my location" no longer costs money on every tap.** The PWA's 📍 button was reverse-geocoding through a direct, uncached call to the Google Geocoding API each time it was pressed - an action a seller can repeat at every stop, with no throttle or cap. It now resolves to the nearest address in the ZIP data already cached on the device, so it makes no network call and incurs no per-request charge. Note: this is only as accurate as the local address data, so it should be re-checked during field testing - if it fills in the wrong house, the fix is better local data, not restoring the billed lookup.

## [3.1.0] - 2026-08-25

### Added
- **Digital payments via Square Checkout.** A third payment option alongside cash/check - the seller shows a QR code, the buyer scans it and pays on their own phone via a Square-hosted checkout page (no account required). Includes a "ready?" confirmation step before the checkout session is created (so the 15-minute link expiry doesn't start until the buyer is actually about to pay), automatic status polling with no manual refresh needed, and a same-shape fallback to cash/check if the seller backs out. Digital sales count toward every sales-total view (the seller's own running total, admin reports, the leaderboard) but are kept separate from the driver's "cash/checks to collect tonight" figure, since nothing physically changes hands for a digital sale.
- **Season management.** Teams, campaigns, and orders are now scoped to a season; a new "Start New Season" admin action retires the prior season's teams (never deletes anything) so next year's rebuild starts clean. The roster-import tool was rebuilt from a destructive full-replace into a safe upsert.
- **Auto-updates.** This plugin now checks GitHub Releases for updates (via [plugin-update-checker](https://github.com/YahnisElsts/plugin-update-checker)) instead of requiring a manual file replacement for every release.

### Fixed
- Driver signup no longer requires the driver's own phone number to be pre-loaded on the roster - only the child's phone (the actual security gate for driver signup) does.
- A member re-signing up after being deactivated is now reactivated instead of staying silently locked out.
- A member can no longer be signed up to two different teams for the same sales day.
- Signup now rejects a phone number that isn't already on the roster instead of silently creating a new member.

## [3.0.2] - 2026-08-25

### PWA Heartbeat Reliability Fixes

#### Fixed
- **Debug Mode toggle** - "Enable Debug Mode" button was completely non-functional due to a nonce-name mismatch between the button and its handler; even when triggered it wrote to option keys nothing else read. Now correctly enables/disables the actual logging flag used by the heartbeat system, the 24h auto-timeout, and the admin Logs page.
- **Heartbeat session-recovery data loss** - when a heartbeat arrived for a session the server had lost track of, the client would recreate the session but then discard that heartbeat's own GPS/activity data instead of retrying it. The recreated session's first heartbeat is now retried instead of dropped.
- **Silent heartbeat-insert failures** - a missing/broken GPS-history table could fail a heartbeat insert with nothing but a PHP error-log line. Failures now also surface as an ERROR row on the admin Logs page.
- **Duplicate GPS call on order save** - every order save fired two sequential 5-second geolocation requests where only one was ever used; removed the dead, unused call. Cuts up to 10 seconds of latency per save in poor-signal areas.

#### A note on heartbeat gaps while a phone is locked

Some heartbeat gaps will still happen when a phone is locked or the app is backgrounded, and that's expected, not a bug. Every mobile browser (iOS Safari and Android Chrome alike) pauses or heavily throttles anything running in a browser tab once the screen locks or the app drops to the background, as a battery-saving measure — this happens to every website and web app, not something specific to this plugin. A web-based PWA has no way to force the phone to keep it running in the background the way a native, app-store-installed app can; building a native app was a deliberate choice this project didn't make, so this is a limitation we're accepting rather than one we're trying to engineer around. What this release *does* fix are the reliability problems that were actually losing data while the app was open and in active use: the debug toggle that made field issues undiagnosable, the server-side bug that threw away a heartbeat's data even after successfully recovering the session, and the wasted GPS time on every save. An occasional missed ping from a brief network blip, or a gap while the phone sits locked in someone's pocket for an extended stretch, is fine by design - the next heartbeat 30 seconds later covers it - and is a different, expected limitation from the bugs fixed above.

## [3.0.1] - 2026-08-25

### Branch Consolidation

- Merged `feature/driver-signup` (last deployed production code, v2.4.121) into `main`; `main` was previously stale at v2.4.114.
- Retired the multi-branch workflow going forward — `main` is now the single line of development for this plugin.
- Version bumped to 3.0.1 as the starting point for the next phase of work (text messaging).

## [2.4.106] - 2026-02-10

### Import/Restore - Enhanced Progress Diagnostics

#### Added
- **Early acknowledgment message** - "Server received file, initializing..." (21%) sent BEFORE streaming setup
  - Helps diagnose if gaps are in network/buffering vs actual processing
  - Appears immediately after upload completes
- **File size display** - Shows backup file size in MB: "Starting restore (2.45 MB backup file)"
- **ZIP extraction progress**:
  - "Extracting backup archive (N files)..." when extraction starts (39%)  
  - "Extracted N files from archive" when extraction completes (39%)
  - Shows exactly what's happening during the 2-minute gap
- **Additional buffer control headers**:
  - `Cache-Control: no-cache` to prevent caching layers
  - Loops through all output buffer levels to ensure clean state
  - `apache_setenv('no-gzip', '1')` to disable compression

#### Changed
- Progress callback now handles special messages with `$stats['message']` parameter
- "Processing backup file..." moved earlier (38%) before extraction begins  
- Moved from "Starting restore operation" (25%) to "Starting restore (X MB backup file)" (23%)

#### Technical Details
**What the gap reveals:**
- **3:26:16**: Upload completes (client knows)
- **3:26:17** (expected): "Server received file, initializing..." (if server responsive)
- **3:26:18** (expected): "Starting restore (2.45 MB backup file)"  
- **3:26:19** (expected): "Preparing to extract backup file..."
- **3:26:20** (expected): "Extracting backup archive (145 files)..."
- **3:26:XX-3:28:YY**: [ZIP EXTRACTION HAPPENING - ~2 minutes for large backups]
- **3:28:33**: "Extracted 145 files from archive"
- **3:28:34+**: Clear operations, then table-by-table imports

**Purpose**: These diagnostic messages will show exactly where time is spent:
- If "Server received file" appears immediately → Server is responsive, gap is in extraction
- If "Server received file" is delayed → Network/web server buffering issue
- If "Extracting..." to "Extracted" is 2 minutes → ZIP file size/corruption is the bottleneck

## [2.4.105] - 2026-02-10

### Import/Restore - Real-Time Streaming Progress

#### Changed
- **PHP Backend (`includes/class-backup-restore.php`)**:
  - Modified `handle_ajax_import()` to stream progress updates in real-time
  - Enable output buffering control to flush incremental updates
  - Added `$progress_callback` parameter to `import_file()`
  - Calls callback after each table completes with stats (imported/updated counts)
  - Streams progress as newline-delimited JSON (type: 'progress' or 'complete')
  - Shows real progress percentages: Upload (0-20%), Clear (25-35%), Tables (40-95%), Complete (100%)

- **JavaScript Frontend (`assets/js/subsales-import-modal.js`)**:
  - Removed fake progress animation (20%→90% in 1-second increments)
  - Added `progress` event listener to process streaming response line-by-line
  - Parses newline-delimited JSON chunks as they arrive from server
  - Updates progress bar with real percentages based on completed tables
  - Shows table-by-table completion: "Addresses: 18,194 imported, 0 updated"
  - Displays clear stages: "Clearing all data...", "Clearing complete"
  - No more 2-minute silent gaps - updates appear as each table processes

#### Fixed
- Import progress now shows actual completion per table instead of fake animation
- User sees which table is being processed in real-time
- Progress bar increments accurately based on completed work (not time)
- Clear operations show before/during/after stages
- Each table completion (e.g., "Orders: 3,456 imported") appears immediately

#### Technical Details
- Streaming protocol: Server sends JSON lines with `type: 'progress'` (updates) or `type: 'complete'` (final)
- Progress calculation: 40% base + (table_count × 5%) per table, capped at 95%
- Upload phase shows transfer progress (0-20%)
- Clear phase shows warning messages (20-35% if restore mode)
- Import phase shows per-table results (40-95%)
- Completion shows final summary with error grouping (100%)

## [2.4.81] - 2026-02-10

### Major Code Refactoring - Backup/Restore System

#### Added
- **New Class**: `Subsales_Backup_Restore` (`includes/class-backup-restore.php`)
  - ~1,100 lines extracted from main plugin file
  - Handles all export, import, and restore operations
  - Complete rewrite of import processor with filename-based detection
  - Supports ALL 12 database tables (was only 5 tables before)
  - Exports complete schema (orders: 21 cols, addresses: 16 cols, all other tables)
  - Auto-geocodes addresses during import if coordinates missing
  - Per-table import statistics in confirmation messages

#### Changed
- **Export System** - Complete overhaul:
  - Now exports 12 tables: orders, teams, members, user_teams, addresses, edit_history, logs, pwa_sessions, pwa_heartbeats, campaigns, signups, team_campaigns
  - Was: 5 tables (orders 8 cols, teams 4 cols, members 6 cols, addresses 9 cols, settings 12 opts)
  - Now: All tables with complete column sets + 16 settings options
  - Adds `BACKUP_INFO.json` metadata file with record counts
  - Better logging throughout export process

- **Import System** - Complete rewrite:
  - Changed from fragile column-name detection to robust filename-based routing
  - Each table type has dedicated import handler
  - Generic table import method reduces code duplication
  - Special handlers for:
    * Addresses (with auto-geocoding)
    * User-teams junction table (compound keys)
    * Signups (compound keys)
    * Team campaigns (compound keys)
  - Comprehensive error handling and logging
  - Returns per-table statistics (imported, updated, skipped)

- **Confirmation Messages** - Enhanced formatting:
  - HTML formatted with per-table breakdowns
  - Shows exactly which tables were processed
  - Displays geocoding and ZIP correction counts
  - Red error highlighting for issues

#### Technical Details
- **Architecture**: Follows modular pattern (like class-database.php, class-rest-api.php)
- **Admin Hooks**: All `admin_post_` handlers registered in class init
- **Backward Compatible**: Existing settings UI unchanged - just better backend
- **Code Reduction**: Main plugin file reduced by ~600 lines (14,735 → 14,135)
- **Maintainability**: Export/import logic now isolated and testable

#### Developer Notes
See `BACKUP_RESTORE_SPEC.md` for complete technical specification including:
- All table schemas (12 tables documented)
- Export structure and file format
- Import modes (merge vs restore)
- Detection strategy
- Testing checklist

## [2.4.39] - 2026-02-05

### Reports Menu Structure Correction

#### Changed
- **Reports Menu** - Now shows single menu item (no submenus):
  - Reports page displays clickable cards for each report
  - Individual report pages hidden from menu but accessible via links
  - Cleaner navigation without cluttered submenu items
- **Report Renaming**:
  - "Team Sales Report" → "Points Report" (better reflects actual purpose)
  - All page titles and references updated

## [2.4.36] - 2026-02-05

### Address Matching Improvements

#### Fixed
- **International Country Code Support** - Parser now recognizes:
  - "EE. UU." (Spanish for USA)
  - "Stati Uniti" (Italian for USA)
  - Previous versions only removed "USA", "US", "United States" causing parse failures for international-formatted addresses
- **Trailing Junk Data Cleanup** - Removes spurious data after main address:
  - Duplicate house numbers at end (e.g., "231 Debbie Dr... 231")
  - Random words (e.g., "Southington none", "Plantsville early")
  - Extra unit descriptors and formatting issues
- **Street Type Normalization Bug** - Fixed regex grouping in alternation patterns
  - Previous: `/\bSTREET|ST\.?\b$/` (incorrect boundary grouping)
  - Now: `/\b(STREET|ST\.?)\b$/` (proper alternation grouping)
  - Ensures consistent normalization of "Street" → "ST", "Drive" → "DR", etc.

#### Added
- **ZIP Code Fallback Matching** - Address Coverage Report now:
  - First attempts exact match with ZIP code
  - Falls back to matching without ZIP if first attempt fails
  - Catches cases where order has wrong ZIP but address is valid
  - Logs "MATCHED WITHOUT ZIP" for debugging wrong ZIP codes

#### Changed
- **City Extraction** - Strips trailing junk words from city names (none, early, unit, apt, #, numbers)
- **Street Name Cleanup** - Removes duplicate house numbers and trailing periods from street names

## [2.4.35] - 2026-02-05

### Reports Menu Reorganization

#### Changed
- **Hierarchical Reports Menu** - Reports now shows landing page with report cards:
  - Reports → Landing page with report cards
  - ├─ Team Sales → Original sales by team report
  - ├─ Address Coverage → Address matching diagnostics
  - Visual card-based interface for better navigation

#### Added
- New `admin/reports-index.php` - Reports landing page with card layout
- Split `render_reports_page()` and `render_team_sales_report()` functions in `class-admin-pages.php`

## [2.0.0.27] - 2024-12-03

### Address Management Consolidation & Auto-Resumable Matching

#### Added
- **Auto-Continuing Overpass Batch Processor** - Click once and walk away!
  - New "Match Addresses with Overpass" button in Address Management tab
  - Automatically processes all addresses in 25-address batches
  - Real-time progress log with batch-by-batch updates
  - No more manual clicking or PHP timeout errors
  - Extended execution time to 5 minutes per batch
- **Unified Address Management Tab** - Single location for all address settings
  - Consolidated Service Area configuration and Address Extracts functionality
  - Enhanced ZIP configuration UI with visual feedback
  - Google Maps API status indicator (green = configured, red = missing)
  - Shows current ZIP count and configured codes
  - Professional card-based layout with clear sections

#### Changed
- **Menu Structure:** Removed standalone "Address Extracts" menu item (now in Settings → Address Management)
- **Tab Navigation:** Removed duplicate "Service Area" tab (merged into Address Management)
- **Single Unified Interface:** All address and ZIP management now in Settings → Address Management
- **Overpass Batch Size:** Reduced from 100 → 25 addresses per batch to prevent timeouts
- **ZIP Storage:** Dual save to both `subsales_served_zips` AND `subsales_served_zipcodes` for backward compatibility

#### Fixed
- **Fatal Error:** Added missing `require_once` for `includes/overpass-matcher.php` (Class not found error)
- **PHP Timeout on Overpass Matching:** Batch processing prevents 500 errors on large address sets
- **Duplicate ZIP Configuration:** Consolidated three separate locations (standalone menu + 2 tabs) into single interface
- **Menu Clutter:** Cleaner admin menu with address management properly nested under Settings

#### Technical Details
- Deleted 88 lines of duplicate ZIP configuration UI
- Removed redundant form handlers (Address Management tab handles all saves)
- Maintains backward compatibility for existing ZIP data
- All features accessible from Settings → Address Management

## [2.0.0.26] - 2024-12-03

### Major Portability Refactor - Location-Agnostic System

**BREAKING CHANGE (Backward Compatible):** Removed all hardcoded Southington, CT location logic. System now works for any city/state with simple ZIP code configuration.

#### Added
- **Service Area Configuration Panel** in Settings → Service Area with ZIP code management UI
- **Dynamic ZIP Code Management** with multi-level fallback chain
- **Google Maps API Integration** for ZIP boundary geocoding and reverse geocoding
- **Location-Agnostic Overpass Queries** that work with any US location
- 7-day transient caching for bounding box calculations
- Visual status indicators for configured ZIPs and API key status
- Expandable technical documentation in admin panel

#### Changed
- **Overpass Matcher:** Complete refactor of `includes/overpass-matcher.php` (~250 lines changed)
  - Removed hardcoded Southington bounding box `[41.56, -72.92, 41.63, -72.84]`
  - Removed hardcoded latitude-based ZIP guessing logic
  - Removed city requirement from Overpass queries
  - Added Google Maps geocoding for all location logic
- **Settings Navigation:** Added "Service Area" tab
- **ZIP Storage:** New `subsales_served_zipcodes` array format (backward compatible with old format)

#### Fixed
- Portability issue: System was hardcoded for Southington, CT only
- Missing ZIP configuration UI visibility
- Geographic assumptions in coordinate-to-ZIP conversion

#### Technical Details
- Google Maps API: Geocoding + Reverse Geocoding (~$1-5/month typical usage)
- Caching: 7-day transient for bounding boxes
- Backward compatible: Auto-defaults to Southington ZIPs (06479, 06489, 06467)
- Graceful fallback when API key unavailable

## [1.1.1] - 2025-10-18

### Fixed
- Fixed database table creation on plugin activation using proper dbDelta SQL formatting
- Fixed admin menu not appearing after fresh installation
- Fixed team creation error handling with specific validation messages
- Consolidated activation hooks into single function for reliable initialization
- Added activation notice to confirm successful database setup
- **Fixed menu separator conflict that caused Comments menu to disappear when plugin activated**
- Removed custom menu separators that interfered with WordPress core menu system

## [1.1.0] - 2025-10-17

### Added
- Top-level admin menu positioned after Comments with visual separators
- Multi-team management system supporting unlimited teams
- Google Maps API key configuration with secure sharing to mobile clients
- Professional dashboard with team and order statistics
- Enhanced Teams Management page with:
  - Team creation with unique access codes
  - Team member management (add/remove)
  - Role-based permissions (Member, Manager, Admin)
  - Last login tracking for team members
- REST API `/config` endpoint for delivering Google Maps API key to authenticated teams
- Database table for teams (`wp_order_sync_teams`) with unique constraints
- Team-level isolation for orders

### Changed
- Admin menu moved from Settings submenu to top-level menu
- Enhanced admin interface with modern WordPress design patterns
- Updated version management workflow for plugin releases
- Improved REST API permission checks for team-based authentication

### Fixed
- REST API closure syntax error in plugin initialization
- Removed duplicate settings blocks causing PHP parse errors
- Corrected plugin version constants and display

## [1.0.0] - 2025-10-17

### Added
- Initial release of Subsales Management plugin
- Complete team management system with role-based access (Member, Manager, Admin)
- WordPress admin interface for plugin configuration
- Team name and access code authentication for mobile app login
- Database tables for orders and team members with automatic creation
- REST API endpoints for order management (CRUD operations)
- REST API endpoints for team authentication and management
- Multiple authentication methods:
  - System-level API key authentication
  - Team-level authentication (team name + access code)
  - Individual member authentication (email + member access code)
- Order synchronization with configurable sync intervals
- Professional admin dashboard with statistics
- Version management system for clean updates
- Proper WordPress plugin standards compliance
- Security features including nonce protection and data sanitization
- Database cleanup on plugin uninstall

### Security
- Proper capability checks for admin access (`manage_options`)
- SQL injection prevention with prepared statements
- Data sanitization for all user inputs
- CSRF protection with WordPress nonces
- Secure API authentication with multiple methods

### Technical
- WordPress 5.0+ compatibility
- PHP 7.4+ requirement
- Database schema versioning for updates
- Clean uninstall with data removal option
- Following WordPress coding standards
- Proper plugin structure and naming conventions

## [Unreleased]

### Planned
- Mobile app integration examples
- Enhanced reporting features
- Export/import functionality
- Advanced team permissions
- Notification system
- Multi-language support