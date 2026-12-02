# QA report — 2 December 2026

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
