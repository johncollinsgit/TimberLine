# Maker Plus · design and value review

**Decision to test** — Does an approved shop owner get enough useful work done each month to renew at $8 per shop, plus applicable tax?

This is a proposed review plan. Its thresholds are targets. No observed time savings, application approvals, sales or renewals are implied.

## 1. Let the maker see the benefit first

Use one line on the offer, “Find markets that fit your shop and spend less time applying.” Keep the free calendar, hosted applications, saved answers, Community and verified identity badges available under their existing rules. A paid badge must never imply organizer approval or verification.

The current offer in `resources/views/marketplace/plus/offer.blade.php` leads with a five-item feature list. Replace the generic pitch with one live, relevant example. Use the maker’s saved area, an optional category and the next four months. Let them change the area without granting GPS access.

| Moment | What appears | One main action |
| --- | --- | --- |
| Exploring | Local market photo, date and town. Show how many current opportunities have checked application details. Give one useful example with its source and last check. | Preview a market |
| No suitable leads | Show the actual coverage, let the maker try a different range or use the free calendar. Show the application assistant with a sample, without implying a local match. | Change area |
| Considering Plus | Show the shop name, $8 per month plus applicable tax, first charge, renewal and end-of-period cancellation. Separate optional alerts. | Continue to checkout |
| Payment pending | Keep their chosen market. Explain confirmation is still pending and prevent another payment. | Check access |
| Returning | Show the most urgent unfinished draft or approaching deadline first. Follow it with saved markets, upcoming deadlines and recent changes. | Continue application or View deadline |
| Ending access | Show the renewal or end date, which shop is affected and what remains readable. | Manage subscription |

A successful return lands on the selected shop’s market or draft. Payment confirmation must come from the verified billing system. Keep payment controls out of the public calendar.

## 2. Use the same design throughout

- Keep the maker header, shop identity, notification bell, bottom navigation and search consistent. Use the same rounded controls and icons as Shop tools. Keep settings and billing one level below the work.
- On phones, use two compact columns for counts such as saved markets and drafts. Give deadlines, questions and documents the full width. Keep one primary action above the keyboard and clear of navigation. Use 44-pixel or larger touch targets, including the full label of a checkbox row.
- On desktop keep the shop sidebar, listing and selected market visible together. Preserve the query, sort, date range, scroll position and draft on return. Keep the summary visible beside the questions where space allows.
- Use original market or maker photography and the watercolor treatment sparingly. Review the empty, loading, expired, changed and offline states as carefully as the happy path. No empty statistic can masquerade as a zero.
- Test at 320, 390, 768, 1024 and 1440 px, keyboard only, large text, reduced motion and both browser engines. Measure icon baselines and active tap areas, not only page width.

## 3. Prove each promise

| Benefit | Passing evidence before promoting it |
| --- | --- |
| Find a suitable market | Check a sample against organizer sources in Upstate SC, western NC and north GA. Record each opening date, deadline and timezone, fee type, eligibility and source URL. Mark unknowns clearly. Exclude elapsed deadlines, duplicates and invitation-only listings from available counts. |
| Know what changed | Recheck each source on a schedule, more frequently near closing. Show a timestamp. If it cannot be checked, show “Check with organizer” and stop deadline claims until reconciled. Never advertise “always current.” |
| Read maker experiences | Show dated public contributions with their event, permission and provenance. Preserve criticism and reporting. Never display private financial data. Show an honest empty state for no reports. |
| Reuse answers | Test a private link, an editable PDF, a scan, an expired URL and a changed form. Preserve existing answers. Rerun affected dependencies only. Show exactly what the maker must finish. Require review before sharing. |
| Use AI assistance | Match synthetic question labels, exercise declined consent, disabled AI and provider timeout. Check every exported answer against its source, with no substitutions for fees, signatures, identity or consent. No files, receipts or personal answers in model logs. |
| Complete an application | Verify an editable filled draft and a supported prefilled link. Ordinary external links get guided copy. The maker submits directly, then marks submitted with optional receipt and undo. An external submission never confirms a booth or pickup. |
| Receive reminders | Exercise opt-in, opt-out, changed time, canceled event, expired access, retries and duplicate jobs. Capture sandbox mail and prove the deep link returns to the right shop and deadline after sign-in. |
| Know if a booth pays | Use sample fees, travel and unit margins. Compare break-even units with hand calculations, including no profit and zero-sales cases. Keep free booth tools free. |
| Trust the subscription | Use sandbox checkout and signed callbacks for two shops. Test duplicate clicks, stale offer, pending payment, decline, delayed and replayed callbacks, renewal, refund, charge dispute and cancellation. Access must never cross shops. Verify read-only access to existing drafts after expiry. Preserve the existing $5 terms and pending attempts. |

## 4. Pilot and decision

1. **Check coverage.** Sample ten listings per area or all available if fewer. Log conflicts by field and resolve incorrect dates, fees and broken application links before showcasing them. A stale or unverified opportunity does not count toward the claimed benefit.
2. **Time the same work.** Have five volunteer makers use comparable applications manually and with Plus, alternating the starting method. Include phone-only makers and at least one owner with two shops. Track elapsed time, taps, retries, wrong answers, help and abandonment. Exclude provider wait time from interaction counts but report it separately.
3. **First useful outcome.** Target a saved verified lead or a resumed draft within three taps from paid Home. At least four of five makers should find a suitable opportunity, prepare a draft, verify submission status and locate cancellation without help. Zero silent answer errors, unauthorized submissions, double charges or cross-shop disclosures.
4. **Monthly value.** At an illustrative $20 per hour, 24 minutes saved covers $8 before tax. Compare the observed median monthly minutes saved with each maker’s own hourly value, or document a newly discovered viable opportunity the maker says justified the cost. Never count projected sales as revenue.
5. **Renewal.** Ask whether they would renew at the displayed price after one full cycle. Separately monitor actual renewal, voluntary cancellations, useful alerts, delivery failures, complaints, manual correction rate and per-shop AI, support and messaging cost. Store only aggregate timings and event counts. Retire claims that fail testing.

## Evidence and release order

- Start with [billing gates](maker-plus-billing.md) and [assistant behavior](maker-dashboard-applications.md). Review the owner, inactive shop, pending shop, organizer, staff and second-shop cases.
- Run the MakerPlus, MakerPlusBilling, MakerPlusPlanner, MakerPlusEntry, MakerPlusOrganizerInvites, MakerPlusFilms and ApplicationAssistant feature suites. Run the paired dashboard report and interrupted draft retry in `tests/e2e/marketplace/maker-tools.spec.ts`. Save dated desktop and phone screenshots and pass or failure evidence.
- Treat isolated fixtures, provider sandbox results, regional source checks and volunteer results as separate evidence. An isolated test cannot prove live billing, delivery, data freshness or willingness to renew.
- Ship the interface and fixes through protected checks. Keep paid enrollment and provider settings unchanged during this review. Resolve price, source quality, ownership or access inconsistencies before expanding availability.
