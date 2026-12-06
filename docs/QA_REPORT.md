# QA report — 2 December 2026

> **Superseded in part (6 Dec 2026).** The approval flow (approve, reject, resubmit window, queue, comments, reminders, escalation) and the 15th entry lock were removed. Rows below that test those are history; the current behaviour and tests are in `docs/API_MOBILE.md`, `MobileAppTest`, `AppAdminTest` and `ProductRateTest`.

Cycle on the Phase 2 + Phase 3 + mobile redesign stack. The web ERP glass styling is owned by the redesign branch and was not edited here. Tests ran only against `yorilife_erp_test`.

## Bugs fixed

### API and sync

| Bug | Fix |
| --- | --- |
| Approving or rejecting did not lock the entry. A second call could change the status after Bonus Calc had already been written. | Approve and reject take `SELECT … FOR UPDATE` and change the status only while it is still `submitted`, in the same transaction as the Bonus Calc write. A repeat returns HTTP 409. |
| Approval wrote Extra Qty back from the row it had read, so an office Extra Qty could be lost. | Approval updates only `sec_qty` and `closing_stock`. |
| An office edit of an approved line updated Bonus Calc and did not copy the new Sec. Qty and Closing Stock onto the app entry. The phone kept the submitted numbers. | After the Bonus Calc save commits, the approved app row is updated with those two quantities. Extra Qty is not sent to the phone. |
| An Admin could approve any employee on days 6–10, even when an immediate manager existed. | Days 6–10: the immediate manager, Super Admin, or an app administrator only when nobody above has an active login. From day 11 an app administrator can approve as well. |
| Dashboard Active Sales Employee filtered `sales_employees.location_id`, which the employee form leaves empty. A state or headquarters filter showed 0. | The count uses `sales_employee_states` and `sales_employee_headquarters`. |
| Forgot-password recorded a successful attempt, so it never reached the lockout. | Each request is recorded as a failure. The reply stays `{ accepted: true }` until the same lockout as sign-in returns HTTP 429. |
| An announcement aimed at the employee list never appeared in the app. | On publish, an app login whose email matches that employee is added as a user recipient, so the phone list and the notification are created. |
| Two profile-change posts could both stay pending. | Migration `000044` allows one pending request per employee. A duplicate returns HTTP 409. |

### Web ERP (no theme or shell CSS)

| Bug | Fix |
| --- | --- |
| All stockists priced the summed quantity with the first stockist's PTS and scheme, so the table did not match the grand total. | `rowSheetValue` sums each stockist's own formula. |

### Yorilife Team

| Bug | Fix |
| --- | --- |
| Home "Go to entries" used the flat outline button. | It uses the glossy primary button. |
| Save and Submit on an entry were flat icon buttons. In light mode the teal icon failed contrast. | Submit is the primary button. Save is the secondary button. Edit keeps an icon in the link colour. |
| The bell and "Mark all read" used colours that disappear on the teal header. | Both use the on-primary colour. |
| A mute switch used a white thumb on a near-white track. | The off track is the strong border and the thumb is the heading colour. |
| Dark mode put a pure white plate behind the logo. | The dark plate is `#e7eef3`. |
| Web cards painted a hard white top edge in dark mode. | The highlight uses the theme token. |
| A picked photo was not checked for JPEG/PNG or 5 MB, and the avatar stayed initials. | The picker rejects the file first and shows the chosen picture. |
| A forced password change never registered the device for push in that session. | Registration runs after the new password is saved. |
| Leaving a screen threw away an unsaved entry, profile form, or team comment. | A return visit refreshes in place. |
| Pull-to-refresh did not pick up office quantities or new comments. | Quantities follow the server while the card is not being edited. Comments follow the latest payload. |
| Days 6–15 said the month was not editable while a rejected product still was. | Home explains that new figures are closed and a rejected product can still be corrected. Entry uses that sentence when a product can still be edited. |
| A failed mark-read still cleared the badge. | The badge drops only after the server accepts it. |
| A failed device or mute load looked like an empty success. | The error is shown and the last good list is kept. |
| "Mark all read" had no error message. | A failure is shown on the screen. |
| A save held across sign-in was dropped when the replay failed. | The held save stays, including through the forced password change. |

## Scenario matrix

Result is **pass** when an automated test asserts it. The fix is the commit that adds this report's code (`Fix two-way sync, approver windows, and mobile primary actions`).

| Scenario | Steps | Expected | Result |
| --- | --- | --- | --- |
| App submit is waiting in the ERP | Employee submits Sec. Qty and Closing Stock on day 3. Super Admin opens the queue on day 7. | The entry is submitted and can be approved. | Pass — `MobileAppTest`, Playwright approval loop |
| Admin is not the day-7 approver | Same entry. An Admin who is not the manager calls approve and opens the queue. | HTTP 403. The queue does not list that entry. | Pass — `testOfficeEditReachesTheAppAndApprovalLeavesExtraQty` |
| Approve writes Bonus Calc | Super Admin approves. | Sec. Qty and Closing Stock match the submission. Extra Qty stays empty. | Pass — `testSubmitApproveWritesBonusCalcWithoutTouchingExtraQty` |
| Second approve | Approve the same entry again. | HTTP 409 `not_submittable`. | Pass — same office-edit test |
| ERP edit returns to the phone | Office saves Sec. Qty 12, Extra Qty 3, Closing Stock 5. | Bonus Calc stores all three. The phone shows 12 and 5, status approved, and no Extra Qty. | Pass — same office-edit test |
| Reject and 2-day resubmit | Reject on day 7. Resubmit on day 8. A new product on day 10. | Resubmit works until the date returned. A new product is `submit_closed`. | Pass — `testRejectReopensOnlyThatProductForTwoDays` |
| After the 15th | Save on day 3, then read and save on day 16. | The month is locked and read-only. The saved quantities remain. A save is HTTP 409. | Pass — `testAfterTheFifteenthThePreviousMonthStaysVisibleReadOnly` |
| Forced password change | Create an employee, sign in with the one-time password. | Other app routes return `password_change_required` until the password changes. | Pass — `testEmployeeAddCreatesLoginAndFirstAppLoginForcesNewPassword` |
| Forgot-password lockout | Six reset requests for one email. | The first five accept. The sixth is HTTP 429. | Pass — `testForgotPasswordLocksOutAndASecondProfileRequestConflicts` |
| One pending profile request | Two change requests in a row. | The second is HTTP 409 `request_pending`. | Pass — same test |
| Targeted announcement | Publish to an employee-list person whose email is the app login. | The phone list and an `announcement_published` notice include it. | Pass — `testTargetedAnnouncementReachesTheMatchingAppLogin` |
| Dashboard state and HQ | Employee linked to a state and headquarters, on the Bonus Calc year. | That filter counts 1. Another state counts 0. | Pass — `testActiveEmployeeFilterUsesStateAndHeadquartersLinks` |
| Dashboard stays live | Edit and delete stockists, products, and employees. | The next dashboard read drops deleted rows and uses the new quantities. | Pass — `DashboardTest` |
| Bonus formulas | Sec. Qty 60, scheme 20+10, PTS 32.91, Extra 10, Closing 5. | Sec. Total 1316.40, Extra 329.10, Sec. Sales 987.30, Closing 164.55. | Pass — `bonus.test.js` |
| All-stockists money | Two lines, PTS 10 and 30, Sec. Qty 1 each. | The combined row's Sec. Total is 40.00, not 20.00. | Pass — `bonus.test.js` |
| Entry lock and rates | Save through the 15th, then after. Super Admin included. | Open through the 15th. HTTP 409 after that. Past months cannot take a new rate. | Pass — `ProductRateTest` |
| Product introduced month | Use a product before its introduction month. | The sheet refuses it. | Pass — `ProductIntroducedTest` |
| Languages | Compare English, Gujarati, and Hindi key trees. | Same keys, including the new home and photo sentences. | Pass — `keys.test.js` |
| Photo file rules | JPEG under 5 MB, a GIF, a JPEG over 5 MB. | Accept, reject type, reject size. | Pass — `photo.test.js` |
| Entry window copy | Days 1–5, a rejected product that can still be edited, nothing editable, locked. | Submit, between, read-only, locked. | Pass — `window.test.js` |
| ERP screens in the browser | Sign in and walk announcements, approvals, auth, Bonus Calc, dashboard, employees, import, products, rates, search, sidebar, theme, users. | Pages render. The product-list export check searches SKU `YC-10` and waits for that product row, so the empty-state row cannot satisfy it. | Pass — Playwright, 73 tests. |

## Paired screenshots

One fixture in `yorilife_erp_test`, clock 3 Nov 2026 so October 2026 is the open month. Employee Meera Shah (`BO-YE26`), manager Kiran Patel, stockists Jay Medico (`YE26-STK1`) and City Pharma (`YE26-STK2`). Products Yori Tablet, Yori Syrup, and Yori Capsule. Files are in `/opt/cursor/artifacts/qa-pairs/`. Each name below has a `-light` and a `-dark` file. The announcement detail shows the pinned title, date, and body. Sign-in fields use a rounded theme-coloured focus border. Light and dark device shots are the same signed-in session (this browser and Office tablet). ERP shots are the 1280 viewport with the sidebar open; a full-page capture had dropped that fixed sidebar and painted the logo over the search. The collapsed rail does not cover the search, so the web theme was not changed.

| App screen | ERP screen | Values that match |
| --- | --- | --- |
| `app-home` | `erp-dashboard` | Meera Shah, October 2026. Dashboard Sec. Qty 5 and Closing Stock Value ₹100.00 are the approved capsule. Sec. Sales Value ₹133.33. |
| `app-entry` and `app-entry-draft` | `erp-approvals` | Jay Medico, Yori Tablet, Draft, Sec. Qty 12.00, Closing Stock 3.00. |
| `app-entry-submitted` | `erp-approvals` | Jay Medico, Yori Syrup, Submitted, Sec. Qty 8.00, Closing Stock 2.00. |
| `app-entry-approved` and `app-team-detail` | `erp-approvals` and `erp-bonus-calc` | Jay Medico, Yori Capsule, Approved, Sec. Qty 5.00, Closing Stock 1.00. Bonus Calc also shows office-only Extra Qty 2.00, PTS 100, scheme 10+5, Sec. Total ₹333.33, Extra Value ₹200.00, Sec. Sales ₹133.33, Closing Stock Value ₹100.00. |
| `app-entry-rejected` | `erp-approvals` | City Pharma, Yori Tablet, Rejected, Sec. Qty 4.00, Closing Stock 2.00. Comment from Kiran Patel: "Please recount closing stock for City Pharma." Resubmit until 5 Nov 2026. |
| `app-team` | `erp-approvals` | Meera Shah, October, counts 1 submitted, 1 rejected, 1 approved, 2 draft. |
| `app-notifications` | `erp-announcement` and `erp-approvals` | Notice "YE26 Submit October figures by 5 November" and the rejection comment. |
| `app-announcements` and `app-announcement-detail` | `erp-announcement` | Title "YE26 Submit October figures by 5 November", pinned, body asking for October Sec. Qty and Closing Stock, published 2 Nov 2026. |
| `app-profile` | `erp-app-users` and `erp-profile-requests` | Meera Shah, BO-YE26, ye26.mobile@example.test. Pending phone change 9000000022 → 9876543210. |
| `app-devices` | `erp-app-users` | The same app login, with this browser plus the seeded "Office tablet". |
| `app-push-mute` | No ERP screen | Entries push is off. Announcements, Profile, Account, and Reminders stay on. The in-app list still has the four notices. |
| `app-appearance`, `app-language`, `app-login`, `app-forgot-password`, `app-new-password` | No shared business row | Login id on the sign-in screen is ye26.mobile@example.test. Forced password change is the screen before Home. |

## Not tested, and why

- A physical phone, Expo Go, and a real Expo push delivery. This environment has no device and push is off unless `EXPO_PUSH_ENABLED` is set.
- The web glass, gloss, and shell colours. Another change on the redesign branch restores the earlier web look. This cycle did not edit `theme.css` or `variable.css`.
- Rate Changes column clipping and a few dark-mode badge colours live in that web theme. They were left for the web-look change so the files would not conflict.

## Phone QA — 3 December 2026

A manager on Android and an employee on iPhone, both on the test API. The employee Entry screen was already open. These are the bugs from that pass, plus the stale-screen cases (the other side changes, then this side pull-to-refresh, tab focus, or the app becoming active again).

### Bugs fixed

| Bug | Fix |
| --- | --- |
| A manager comment was saved and the employee was notified, but the open Entry card never showed it. Pull-to-refresh and tab focus reloaded products, and the card refetched comments only when the entry id or status changed. A comment changes neither. | `GET /api/mobile/v1/stockists/{id}/products` now includes `comments` on every product, the same list the team screen already had. The Entry card renders `product.comments`, so a refresh with the same status shows the new comment. Opening the notice scrolls to that product and outlines it. |
| An `entry_comment` notice said only that a comment was added. | The payload and the English, Gujarati, and Hindi sentence include the commenter, the product, and a short snippet. The phone tray uses the same facts. Tapping opens Entry on that product. Approve, reject, and office-edit notices that carry a product id do the same. |
| A wrong password painted an empty red box. The banner text had `flex: 1` inside a column, so its height was 0. `ApiError` also did not keep `message` on the instance. | The banner is a row and the text keeps its height. `ApiError` sets `this.message` to the server sentence. |
| The unread badge stayed put while the employee remained on Entry, Team, Announcements, or Profile. | Those screens refresh the badge when they load. Coming back to the app refreshes the badge and the screen that is already open. |
| App Approvals, the approval detail, Profile Requests, and the announcement list stayed on the first read while the browser tab was left open. | Those pages reload quietly when the window is focused again. They do not flash a full-page spinner. The dashboard already did this. Bonus Calc does not, because a quiet reload would wipe quantities that have not been saved. |

### Live-screen matrix

"Refresh" means pull-to-refresh, leaving the tab and coming back, or the app becoming active again. The ERP column is the next read after the browser window is focused, or the route is opened again. Result is **pass** when an automated test asserts the refetch, **fixed** when this pass changed the client or the payload so that refetch is visible, and **open** when it could not be proven here.

| Scenario | Stale screen | After refresh | Notice | Result |
| --- | --- | --- | --- | --- |
| Sign-in, wrong password | Login is open | The red banner shows "The email or password is incorrect." | None | Fixed — `apiError.test.js`, `errorBanner.test.js` |
| Forgot-password lockout | Five accepts, the sixth is HTTP 429, and the reply never says whether the email exists | Same on the next request | None | Pass — `testForgotPasswordLocksOutAndASecondProfileRequestConflicts` |
| Forced password change | Other routes stay `password_change_required` until the new password is saved | The next `GET /month` works | None | Pass — `testEmployeeAddCreatesLoginAndFirstAppLoginForcesNewPassword` |
| Draft save | Entry is open | The next products read has the draft quantities. The card keeps them while it is not being edited | None | Pass — products payload; the card copies `entry.secQty` when it is not editing |
| Submit | Manager team list is open | The next team read counts the product as submitted. The employee card shows Submitted and is not editable | `entry_submitted` opens that team member | Pass — `testRepeatSubmitWithTheSameQuantitiesDoesNotNotifyTwice` and the team focus reload |
| Manager comment, no status change | Employee Entry is open on that product | The next products read includes the comment. Status stays `submitted` | `entry_comment` names the commenter, product, and snippet, and opens that product | Fixed — `testEmployeeProductsRefreshIncludesAStandaloneManagerComment`, Playwright `mobile-comment-refresh.spec.js`, `comments.test.js` |
| ERP approve | Employee Entry is open | The next products read is approved. Bonus Calc has Sec. Qty and Closing Stock. Extra Qty is unchanged | `entry_approved` opens that product | Pass — `testSubmitApproveWritesBonusCalcWithoutTouchingExtraQty`, `testOfficeEditReachesTheAppAndApprovalLeavesExtraQty` |
| ERP reject with a comment | Employee Entry is open | The next products read is rejected, the comment is on the card, and `resubmitUntil` is set | `entry_rejected` opens that product | Pass — `testRejectReopensOnlyThatProductForTwoDays` |
| Resubmit after reject | Approvals detail is open | The next approval read is submitted again. A different product outside the window stays closed | `entry_submitted` | Pass — same reject test. The approval page reloads when the window is focused |
| Office edit of Sec. Qty and Closing Stock | Employee Entry is open | The next products read has the office quantities. Extra Qty is not on the phone | `office_edit` opens that product | Pass — `testOfficeEditReachesTheAppAndApprovalLeavesExtraQty` |
| Days 1–5, 6–10, 11–15, and the lock | Entry and Home are open as the clock moves | Home and Entry copy follow `canSubmit` and the rejected-product window. After the 15th the month is read-only and a save is HTTP 409 | Deadline notices are one per day | Pass — `window.test.js`, `testAfterTheFifteenthThePreviousMonthStaysVisibleReadOnly`, `AppDeadlineService` |
| Bonus Calc money | The month sheet is open | Reopening the month loads the saved lines. An open sheet is not replaced underneath unsaved quantities | None | Pass for the formula — `bonus.test.js`. Open for a live overwrite of an unsaved sheet |
| Notification list, badge, mark read | Entry is open when the comment is created | The next notification read has the comment notice. Mark read drops it from the unread list. The badge refreshes with the screen | Tap opens the product | Fixed — the comment test marks the notice read. Badge refresh is on tab load and when the app becomes active |
| Targeted announcement | Announcements is open | The next list and detail read include a published notice aimed at that login | `announcement_published` opens that notice | Pass — `testTargetedAnnouncementReachesTheMatchingAppLogin`. The list and the detail reload on focus and when the app becomes active |
| Profile change | Profile is open, then ERP approves or rejects | The next profile read replaces the pending request. Unsaved profile fields are kept | `profile_change_approved` or `profile_change_rejected` opens Profile | Pass — `testForgotPasswordLocksOutAndASecondProfileRequestConflicts` for the pending conflict. The profile screen reloads on focus. ERP Profile Requests reloads when the window is focused |
| Devices and push registration | Profile is open | The next devices read is the current token list. Push registration still runs after a forced password change | None | Pass — `testDeviceLogoutRevokesOnlyThatDevice`. A real Expo push was not sent |
| Language and theme | The open screen | Copy and colours follow the saved language and theme. They are not server state | None | Pass — `keys.test.js`. Light and dark shots are the same fixture |

### Not proven on two physical phones

- Both handsets were not in this environment, so the Android and iPhone session was not repeated on hardware. The API refetch and the Entry card binding are what that session was missing.
- Expo push delivery. The in-app notice is stored and the tray sentence is built. Nothing here sends it to FCM or APNs.
- Bonus Calc left open with unsaved quantities. A background reload would discard that draft, so the sheet still loads when the month is opened again.

Screenshots, light and dark, in `/opt/cursor/artifacts/qa-pairs/`: `app-entry-submitted` (Yori Syrup stays Submitted, Kiran Patel's comment on the card), `app-notifications` (the comment sentence with name, product, and snippet), and `app-login-error` (the red banner reads "The email or password is incorrect.").

## Round 4 — Home and headers (5 December 2026)

Mobile UI only. The web ERP theme was not changed.

| Change | Where |
| --- | --- |
| Every stack and tab title is left-aligned, with the screen icon before the name, on iOS, Android, and the web build. | `stackHeaderOptions` |
| Home reads "Hello," then the name, then the designation in brackets when the employee record has one. | Home greeting |
| The Today line uses the device date. `EXPO_PUBLIC_TEST_TODAY` is sent to the API only in a development bundle. A production bundle ignores it. | `clockToday` |
| The open-month card labels the shared deadlines: employees submit on day 5, managers approve on day 10, the office closes on day 15. The signed-in role's own deadline is the prominent line. The day numbers come from `AppClock` and `MonthClock`. | Month payload `deadlines` |
| Buttons use Title Case and have no border. | `AppButton` |
| An employee sees Stockists and Notifications. A manager sees Notifications, Employees, and Team Stockists, plus My Stockists when they have their own stockist or sales entry. Team counts are omitted from an employee's payload. | `GET /api/mobile/v1/month` `summary` |

Pass — `testHomeSummaryFollowsTheRoleAndUsesTheSharedDeadlines`, `homeSummary.test.js`, `clock.test.js`, `chrome.test.js`, `titleCase.test.js`.

## Round 5 — Profile, header icon, Open Month wording, Profile Requests (5 December 2026)

Mobile UI plus backend behaviour. The web ERP design was not changed; the Profile Requests table only uses existing `DataTable` options.

| Change | Where |
| --- | --- |
| The Home title showed an empty circle. Expo Router reports Home as the bare `(tabs)` group, which had no icon. Groups are now skipped and Home maps to the home icon; unknown names fall back to home, never a blank circle. | `headerIcon.js` `screenFromSegments` |
| Profile top row: photo on the left with a pencil badge on its top-right corner; name with the employee code in brackets, designation below. The "Change photo" button is gone. | Profile hero |
| The pencil opens a bottom sheet: Take Photo (camera, with permission), Upload Photo (gallery), and "JPEG or PNG, up to 5 MB." Upload validation and the API are unchanged. A saved photo now loads again after a restart (`GET /api/mobile/v1/profile/photo`, data URL). | Photo sheet |
| "Request a change" is now "Profile Details". Its note sits at the bottom of the card; the "photo updates immediately" sentence is removed. | Profile Details card |
| One status line only: green "Request sent" right after sending, otherwise amber "A change is waiting for office approval." (it was shown twice). | Profile Details card |
| Employees can always edit. A pending request no longer locks the form; the form shows the values that are waiting. Sending again replaces the pending request: the older one is closed as rejected with "Replaced by a newer request from the app." (no schema change; the one-pending unique key still holds). | `AppProfileService::requestChange`, `AppProfileRepository::supersedePending` |
| Devices / sign out other devices is removed from the app. The backend endpoints are unchanged. | Profile |
| Push switches: the optimistic update now adds a missing category row, reverts on failure, and uses `ios_backgroundColor`; Android thumb colours come from theme tokens. | `withPreference` |
| Cards are opaque (`surface` / `border`) on Android and iOS. The see-through glass let the Android elevation shadow bleed through and looked muddy in light mode. Web keeps the glass. | `Card` |
| More space between fields and buttons, and above Sign Out. | Profile |
| Open Month: every deadline row looks the same for employees and managers; the role's own highlighted lead line is removed. Copy reads "Employees submit by 5th of the month", "Managers approve by 10th of the month", "Office closes by 15th of the month" (Gujarati and Hindi: "મહિનાની 5 તારીખ", "महीने की 5 तारीख"). | Home, `ordinal.js` |
| Profile Requests (ERP): Employee column pinned, Actions pinned on the right, Reviewed column and truncated Review comment in non-pending views, so Approve and Reject stay visible when the table scrolls sideways. | `ProfileRequestsPage` |

Why app requests did not show in the ERP on the office PC: the phone app talks to the test API (port 8002, database `yorilife_erp_test`), while the ERP opened in Chrome (port 5173) talks to the live API (port 8000, database `yorilife_erp`). The requests were saved, in the test database. The listing code itself was correct. For QA a second ERP dev server runs on port 5174 against the test API (`frontend/vite.test-erp.config.mjs`, local only); app-submitted requests show there.

Why the Today date stayed on 3 November: Metro had been started with `EXPO_PUBLIC_TEST_TODAY=2026-11-03`, so the development bundle sent `X-Test-Today` and the testing API used it. Metro now runs without it and Home shows the real date.

Pass — backend PHPUnit 207 tests (3528 assertions) including `testForgotPasswordLocksOutAndASecondProfileRequestReplacesThePendingOne` and `testAppSubmittedProfileRequestShowsInTheErpListAndAReplacementKeepsOneRow`; frontend unit 135; mobile unit 40 (`form.test.js`, `ordinal.test.js`, `chrome.test.js` added or extended).

Not run — the Playwright e2e suite (needs `E2E_PASSWORD` and reseeds the shared test database). Camera capture was not exercised on hardware; the web build only shows the sheet.

Follow-up on 5 December 2026: the Profile Requests Employee column is now exactly as wide as the name (no ellipsis, no fixed cap). The cap and ellipsis stay only on Bonus Calc's year list. Mobile icons now use the ERP's Bootstrap Icons 1.13.2 font (vendored, no new package): Home is the Dashboard speedometer, Entry is clipboard-check, Team/Employees are people, Notices are the megaphone, Profile is person, Notifications are the bell, Stockists are the shop, and photo actions use pencil, camera and image.
