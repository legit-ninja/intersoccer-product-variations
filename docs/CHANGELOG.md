# Changelog

All notable changes to the InterSoccer Product Variations plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.12.7] - 2026-12-07

### Fixed
- Repairing or switching the selected child on an order now keeps the assignment in place, and new orders store term labels in the order's language with canonical slugs (#183).

## [2.12.5] - 2026-12-05

### Fixed
- When an admin saves product attributes or variations with the admin language set to something other than the product's language, the terms stay in the product's language instead of being rewritten (#221).

## [2.12.4] - 2026-12-04

### Added
- Course variations have a "Charge the full course price (do not reduce the price for a late start)" checkbox. When ticked, the course sells at its full course price after it has started, on the product page, in the price AJAX calls, in the cart, and at checkout. It is off by default, so existing courses price as before. The setting is copied to the French and German variations. The first time the box is ticked, the parent product's variation price cache is cleared, including on the French and German copies (#218).
- A course with that box ticked does not receive the same-season course discount. It still counts as a first course, so an unlocked second course in the same season can still be reduced. Other discounts, including the course sibling (second-child) rate, are unchanged. The product editor shows a warning next to the checkbox that a locked course ignores late-start reductions, gets no same-season discount, and is still charged in full if 0 sessions remain. The cart discount note uses the same cheap-to-expensive order as the totals callback and is only attached to the line that actually received the discount (#219).

## [2.12.3] - 2026-12-03

### Added
- Program Manager product detail view now shows each course variation's start date, end date, and total sessions as read-only text (#215).
- A non-blocking admin warning when a course variation's start date is not on its course day, or when a listed holiday falls on a different weekday or outside the start-to-end range (#216).

## [2.11.25] - 2026-11-25

### Added
- Capability-gated Advanced tools admin page for product and order repairs, with Preview then typed APPLY / GLOBAL / DELETE, JSON backups, and language-safe venue and attribute writes (#211). This includes the season-label repair (#207), course-date repair (#208), and Swiss admin date inputs (#209).

## [2.11.4] - 2026-11-03

### Fixed
- Camp Times: new terms typed as `08:30-15:30`, `8:30 - 15:30` or `10h00-15h30` were rejected by the strict HHMM-HHMM check. They are now converted to `0830-1530` before validation, in both the WooCommerce attribute screen and the Program Manager (#173).

## [2.11.2] - 2026-11-01

### Fixed
- Orders that store EN term names now show the FR/DE term names (#143, issue #138).
- FR/DE order dates display correctly, and My Account no longer shows a None medical row (#144, issue #139).

## [2.11.1] - 2026-11-01

### Fixed
- Customer UI now inherits the Cloe Brooks theme and WooCommerce styles (#126).
- FR checkout shows course-time labels in French format (#158).
- Variation prices pass through correctly after the price-callback signature fix (#169, issue #166).
- DE course days resolve through the WPML English term, so proration works for German orders (#168, issue #167).

## [2.10.31] - 2026-10-31

Note: v2.10.30.1 failed to publish because the publish workflow rejects four-part versions, so nothing shipped under it. This release ships the same changes.

### Fixed
- Order display: show each line-item attribute once (#127).
- FR/DE customer order text: Year label, one medical row, readable values, cart labels (#132).

## [2.10.30] - 2026-10-30

### Fixed
- Camp Times catalog terms: validate strict HHMM-HHMM ranges (start before end) instead of locking to the two registry default slugs only. WPML suffixed slugs on assigned terms remain accepted when the term name is a valid range.
- Product save (#134): block invalid publish in `wp_insert_post_data` before the post status is written, using submitted attribute/taxonomy values from the classic product edit form (`editpost`, matching post ID, WooCommerce meta nonce); fall back to stored product attributes when no `pa_*` payload is posted. Scope excludes Quick Edit, bulk edit, REST, and programmatic saves. Enforcement runs on the default-language product only—WPML translation products are skipped (twin safety: the original never transitions to publish, so WPML cannot sync publish to translations). Already-live products (`publish`, `future`, `private`) are never demoted; validation failures while requesting publish show a one-time admin notice after redirect (including private → publish; private → private stays silent). Pre-write **Publish blocked.** notices are retained through `woocommerce_admin_process_product_object`.

## [2.9.28] - 2026-09-28

### Changed
- Calendar version cut covering merged work from #46 (ATC harden / earlier-assign) and #47 (redeclare hotfix).

## [2.9.4] - 2026-09-23

### Fixed
- Retain Base Price on Order Meta Repair: repair tool no longer strips `_base_price` from order line items, preserving accurate discount calculations on repaired orders.
- Camp Week Index hidden from customer surfaces only (thank-you pages, emails, My Account); data retained for admin order views and Reports & Rosters.

See [PR #43](https://github.com/legit-ninja/intersoccer-product-variations/pull/43) for details.

## [2.9.3] - 2026-09-22

### Fixed
- Hide internal order-item meta from customer surfaces (thank-you, emails, My Account): assigned player keys, taxonomy `attribute_pa_*` / `pa_*`, player-index leftovers, and underscore-prefixed `_camp_*` / `_intersoccer_*` keys. Admin order views and Reports & Rosters raw reads stay unchanged.
- Dual-write `_assigned_player` / `_assigned_player_id` alongside the bare keys so readers can migrate without a hard cutover.

### Added
- Program Manager year-roll UI after Duplicate to year: muted next-step helper, hold-on-complete progress overlay with Draft links, draft-only lifecycle banner, and a Scaffold CTA when variations are missing.

## [2.9.2] - 2026-09-16

### Added
- Program Manager and catalog term-shape gates: reject year-qualified seasons, non-bare years, and activity-type / girls-only / weekday / booking-type / camp-times terms outside registry defaults. Venues and cities stay free-form with EN slugs.
- Required parent facets from `intersoccer_attr_required($type, 'parent')` now block publish (drafts may stay incomplete).
- Checkout/repair dual-write of language-neutral `_intersoccer_canonical_*` order-line keys (activity type, girls only 0/1, booking type, venue, canton, age group, camp terms) plus existing `_camp_*`.
- Campaign Offers: Restrict to distressed events + Refresh list. Snapshots Critical/Low variation IDs from Reports & Rosters; eligibility accepts variation IDs. Empty product allowlist still means all products unless the restrict flag is on.

## [2.7.27] - 2026-07-27

### Added
- Program Manager course create: Course Day multi-select and day × age × venue matrix (course times assigned per variation).
- Program Manager Edit Program: Draft / Publish / Private status control (reuses quick-edit AJAX).
- Program Manager variation Course Time dropdown on course detail.
- Create-wizard course schedule fields (start date, weeks, holidays) and regular price applied on create.

### Fixed
- Create wizard Step 2→4 handoff: parent attributes and matrix snapshot when Step 2 is hidden (JSON payload).
- Course times no longer required on parent at create; set per SKU on Edit Program.

## [2.7.25] - 2026-07-25

### Added
- Program Manager repair for camp Venue and Camp Term on variations (promote parent-only facets, repair AJAX/UI, admin attribute refresh hook).
- Program Manager publish / draft / all status views and Include drafts checkbox.
- Documentation: language-neutral canonical order-item meta contract (`docs/ORDER-META-CONTRACT.md`).

### Changed
- Birthday product typing and attribute completeness scoring (retype mis-tagged birthday products; exclude camp-only attrs from birthday scoring).

## [1.10.16] - 2025-10-16

### Added
- Comprehensive logging to diagnose French single-days booking issue
- Validation to prevent single-day camp registration without any days selected
- Late Pick Up checkbox enabled by default for camp variations with improved styling

### Fixed
- AJAX handler for camp pricing in Elementor widgets
- Camp variation hook firing issues with detailed debug logging
- Camp detection simplified to use `intersoccer_is_camp()` on parent product

### Changed
- Replaced `woocommerce_wp_checkbox` with manual HTML for better control
- Updated camp detection to check variation attributes directly
- Moved Late Pick Up enable/disable to variation level for finer control

## [1.10.15] - 2025-10-14

### Added
- Per-product Late Pick Up enable/disable option
- Detailed debug logging for camp variation hooks investigation
- Debug output for checkbox rendering

### Changed
- Late Pick Up feature now configurable at variation level instead of globally

## [1.10.14] - 2025-10-09

### Fixed
- Weekly rate calculation for courses and remaining sessions
- Parent product attributes now properly added to order item metadata

### Changed
- Updated README.md with accurate plugin description based on current codebase review

## [1.10.13] - 2025-10-08

### Added
- Add-to-cart button now disabled until price calculations are complete for courses
- Add-to-cart button disabled until single-day price is updated for camps

### Improved
- User experience by preventing cart additions with incomplete pricing

## [1.10.12] - 2025-10-06

### Changed
- Version numbering format updated

## [1.10.11] - 2025-10-05

### Added
- Late pick up options for camps with configurable pricing

### Changed
- Version bump for late pickup feature release

## [1.10.10] - 2025-09-08

### Added
- Auto-expire products feature to automatically remove outdated bookings

## [1.10.9] - 2025-08-25

### Added
- Course end-date recalculation to variation health page for admin monitoring

## [1.10.8] - 2025-08-23

### Changed
- Admin UI overhaul with improved interface and order updates
- Removed duplicate metadata in order items for cleaner data storage

### Improved
- Order item metadata and meta display during checkout

## [1.10.7] - 2025-08-17

### Fixed
- Cart and checkout discount reliability improvements
- WooCommerce modifications refactored for better reliability

### Changed
- Refactored WooCommerce modifications for modular maintenance

## [1.10.6] - 2025-08-08

### Fixed
- Course end-date calculation corrected
- Order item metadata restored and reinforced

### Changed
- Refactored WooCommerce modifications for modular maintenance
- Cart items metadata formatting corrected

## [1.10.5] - 2025-08-05

### Fixed
- End-date calculation for courses corrected
- All metadata now properly saved to order items

## [1.10.4] - 2025-07-30

### Added
- Logging for rendering discount checkout
- Improved logging and validation throughout

### Fixed
- Course duration now includes holidays correctly
- Multi-day select visibility restored
- Color of meta attributes in single-product template
- Extra text removed from holiday display

### Changed
- Updated camp select CSS for better appearance
- Updated AJAX handling for more reliable operations
- Reinforced item metadata handling

## [1.10.3] - 2025-07-27

### Fixed
- Course start and end dates forced to correct values
- Start and end dates for courses fixed

## [1.10.2] - 2025-07-22

### Added
- Holiday field for courses with proper scheduling
- Remaining weeks message fixed for courses

### Fixed
- Family and combo discounts calculation
- Multi-holidays support for variations

---

## Version History Summary

- **1.10.16** (Current) - French booking diagnostics, camp validation, Late Pick Up improvements
- **1.10.15** - Per-product Late Pick Up controls
- **1.10.14** - Course pricing calculations and metadata fixes
- **1.10.13** - Cart button UX improvements
- **1.10.12-11** - Late pick up feature introduction
- **1.10.10** - Auto-expire products
- **1.10.9** - Course health monitoring
- **1.10.8** - Admin UI overhaul
- **1.10.7** - Discount reliability improvements
- **1.10.6** - Course calculations and metadata fixes
- **1.10.5** - Order metadata improvements
- **1.10.4** - Holiday support and UI fixes
- **1.10.3** - Course date calculations
- **1.10.2** - Holiday fields and discount fixes

## Development Guidelines

### Creating a Release
1. Update version in `intersoccer-product-variations.php`
2. Update this CHANGELOG.md with new version section
3. Update README.md version if needed
4. Commit changes: `git commit -m "Release version X.Y.Z"`
5. Create tag: `git tag -a vX.Y.Z -m "Version X.Y.Z"`
6. Push with tags: `git push origin --tags`
7. Create release package for distribution

### Commit Message Guidelines
- Use clear, descriptive commit messages
- Prefix with category when appropriate (fix:, feat:, refactor:, debug:)
- Reference issue numbers when applicable
- Keep commits focused on single concerns

### Testing Before Release
- Run PHPUnit tests: `task test`
- Test on staging environment
- Verify all discount calculations
- Check multilingual support (EN, DE, FR)
- Validate pricing for camps and courses

## Contributors
- Jeremy Lee (Primary Developer)

## License
GPL-2.0 or later
