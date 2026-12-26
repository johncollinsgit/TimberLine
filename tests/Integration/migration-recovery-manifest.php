<?php

declare(strict_types=1);

return [
    '2026_12_26_181100_create_marketplace_squarespace_variants.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore both listing and remote variant uniqueness after partial DDL without losing the stock source on rollback.'],
    ],
    '2026_12_26_181000_create_marketplace_squarespace_stores.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore missing ownership indexes and keep the encrypted grant and original website through replay.'],
    ],
    '2026_12_26_100300_create_maker_plus_subscriptions.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore interrupted subscription indexes while preserving consent and unique provider receipts across replay and rollback.'],
    ],
    '2026_12_26_100000_add_marketplace_personal_circles.php' => [
        'test' => 'tests/Integration/MarketplaceCirclesMySqlRecoveryTest.php',
        'scenarios' => ['Resume after changing the founder column and adding visibility while retaining memberships, removals and private choices.'],
    ],
    '2026_12_26_100100_add_marketplace_circle_polls.php' => [
        'test' => 'tests/Integration/MarketplaceCirclePollsMySqlRecoveryTest.php',
        'scenarios' => ['Resume after adding choices but before creating votes. Preserve options and one ballot per person on replay.'],
    ],
    '2026_12_21_030000_create_marketplace_product_reviews.php' => [
        'test' => 'tests/Integration/MarketplaceReviewMySqlRecoveryTest.php',
        'scenarios' => ['Review retained before report table creation', 'Review and report retained before migration bookkeeping'],
    ],
    '2026_12_21_040000_add_marketplace_rsvp_choices.php' => [
        'test' => 'tests/Integration/MarketRsvpChoicesMySqlRecoveryTest.php',
        'scenarios' => ['Resume partial attendance preferences and a missing reminder index without changing opt-outs or sharing any names by default.'],
    ],
    '2026_12_16_010000_add_marketplace_text_choices.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Resume a partially applied topic migration without enabling new text topics or overwriting existing consent.'],
    ],
    '2026_12_16_190001_create_website_wishlist_items.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['Resume interrupted wishlist indexing and customer and product constraints while retaining a prior saved item.'],
    ],
    '2026_12_16_190002_create_website_product_reviews_table.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['Restore missing public and uniqueness indexes without changing encrypted pending reviews. Reject duplicate reviews and altered uniqueness after replay and code rollback.'],
    ],
    '2026_12_13_001500_create_marketplace_video_likes.php' => [
        'test' => 'tests/Integration/MarketplaceVideoMySqlRecoveryTest.php',
        'scenarios' => ['Restore interrupted video and member foreign keys while preserving the liked edition through replay and application rollback.'],
    ],
    '2026_12_12_153000_create_marketplace_market_programs.php' => [
        'test' => 'tests/Integration/MarketProgramsMySqlRecoveryTest.php',
        'scenarios' => ['Repair interrupted booth invoice and market preference indexes on replay without losing prior choices.'],
    ],
    '2026_12_12_150000_create_marketplace_vendor_accounts.php' => [
        'test' => 'tests/Integration/MarketplaceVendorMySqlRecoveryTest.php',
        'scenarios' => ['Repair missing event-scoped maker, contact and overdue hold keys after creating the vendor table and preserve recorded payments and agreements.'],
    ],
    '2026_12_12_110000_add_marketplace_video_comments.php' => [
        'test' => 'tests/Integration/MarketplaceVideoMySqlRecoveryTest.php',
        'scenarios' => ['Restore the missing video comment index after both columns exist and preserve the reviewed video edition and moderation history on replay.'],
    ],
    '2026_12_11_020000_create_marketplace_maker_conversations.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore a missing message relationship and deduplication index while preserving conversations and follower opt-outs on replay.'],
    ],
    '2026_12_11_030000_add_saved_event_change_alert_preferences.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['retain existing per-event email consent while repairing a missing SMS column and outbox index'],
    ],
    '2026_12_11_010000_add_direct_shopify_channel_to_variants.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['retained installation column before nullable legacy fields and unique index; preserve legacy and standalone rows on rerun'],
    ],
    '2026_12_11_000000_create_marketplace_event_alerts.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['restore a missing alert foreign key and deduplication index after committed DDL while retaining an existing delivery'],
    ],
    '2026_12_10_220000_create_marketplace_social_logins.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the provider subject uniqueness and identity relationship after partial DDL while retaining the original confirmed association.'],
    ],
    '2026_12_08_010000_add_market_cover_and_redirect.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Resume after an event cover was stored and before the superseded market link was created.'],
    ],
    '2026_12_08_140000_create_marketplace_social_communities.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Replay circle and friendship indexes after partial DDL, preserving the original block and supporter opt-out.'],
    ],
    '2026_12_08_110000_create_marketplace_returns.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the request uniqueness and line status indexes after durable table creation, retaining the original buyer correspondence on replay.'],
    ],
    '2026_12_08_110000_create_marketplace_local_ads.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the eligible-date and daily viewer/report deduplication indexes after interrupted DDL, retaining approval and measured totals.'],
    ],
    '2026_12_08_090000_create_marketplace_event_pickups.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Resume offer, ask, deadline and organizer settlement indexes after prior tables were committed while retaining pickup terms and signed organizer amounts.'],
    ],
    '2026_12_08_080000_create_marketplace_community.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Recover missing feed and request indexes and the trailing likes table while retaining moderation and ungranted feature consent.'],
    ],
    '2026_12_07_230000_create_marketplace_market_sources.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Repair the source-key unique index after durable table creation and retain the original occurrence and verification metadata through replay.'],
    ],
    '2026_12_08_001000_create_marketplace_identity_factors_table.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the identity foreign key while preserving the encrypted authenticator, consumed counter, recovery hashes and revoked session version.'],
    ],
    '2026_12_07_235000_create_marketplace_support_messages.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the tenant foreign key and provider replay key after partial DDL while retaining encrypted messages and read receipts.'],
    ],
    '2026_12_07_210200_create_marketplace_customer_notifications.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the unread index without changing the recipient, delivery key, or read state.'],
    ],
    '2026_12_07_173100_create_marketplace_ad_reports.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore missing unique day index after table creation while retaining the operator report.'],
    ],
    '2026_12_07_120000_create_marketplace_market_organizers.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the identity and market uniqueness constraint and review queue index after durable table creation, preserving existing access decisions.'],
    ],
    '2026_12_07_210100_create_marketplace_customer_top_eights.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Restore the missing share index after table creation and retain customer choices through replay and rollback.'],
    ],
    '2026_12_04_200000_create_workspace_carrier_key_owners.php' => [
        'test' => 'tests/Integration/WorkspaceCarrierKeyMySqlRecoveryTest.php',
        'scenarios' => ['first table durably created without primary/foreign keys before the second table',
            'review table present without foreign key, and ownership backfill committed before migration bookkeeping'],
    ],
    '2026_12_07_234000_create_marketplace_channel_variants_table.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['Resume after a retained selection table loses its deduplication and source lookup indexes, preserving seller choices across replay and rollback.'],
    ],
    '2026_12_03_220000_create_marketplace_studio_live_shows.php' => [
        'test' => 'tests/Integration/MarketplaceVideoMySqlRecoveryTest.php',
        'scenarios' => ['Restore the maker foreign key and missing discovery indexes after partial DDL, preserving the saved show through replay and rollback.'],
    ],
    '2026_12_01_200000_create_trajectory_cash_forecasts.php' => [
        'test' => 'tests/Integration/TrajectoryCashForecastMySqlRecoveryTest.php',
        'scenarios' => ['Restore the missing space foreign key after the table commits, retaining encrypted forecasts across retries and application rollback.'],
    ],
    '2026_12_01_180000_create_dance_registration_tables.php' => [
        'test' => 'tests/Integration/DanceMySqlMigrationRecoveryTest.php',
        'scenarios' => ['Resume after the schedule table commits, restore missing tenant indexes, and retain family accounts, used sign-in links, and encrypted registrations through retries and application rollback.'],
    ],
    '2026_11_26_120000_add_budget_account_to_trajectory_allocation_details.php' => [
        'test' => 'tests/Integration/TrajectoryAttributionMySqlRecoveryTest.php',
        'scenarios' => ['Retain historic amounts and optional planning account through retries and rollback.'],
    ],
    '2026_11_22_140000_add_marketplace_video_themes.php' => [
        'test' => 'tests/Integration/MarketplaceVideoMySqlRecoveryTest.php',
        'scenarios' => ['Default maker showcase theme for retained uploads, missing discovery index repair and repeat migration.'],
    ],
    '2026_11_22_010000_create_marketplace_videos.php' => [
        'test' => 'tests/Integration/MarketplaceVideoMySqlRecoveryTest.php',
        'scenarios' => ['Retained rows survive interrupted creation, missing indexes, replay and application rollback.'],
    ],
    '2026_11_22_100000_create_maker_video_catalog_sources.php' => [
        'test' => 'tests/Integration/MakerVideoCatalogMySqlRecoveryTest.php',
        'scenarios' => ['Retained rows survive interrupted creation, missing indexes, replay and application rollback.'],
    ],
    '2026_11_22_100100_add_video_tag_to_marketplace_order_lines.php' => [
        'test' => 'tests/Integration/MakerVideoCatalogMySqlRecoveryTest.php',
        'scenarios' => ['Retained rows survive interrupted creation, missing indexes, replay and application rollback.'],
    ],
    '2026_11_22_110000_create_studio_offers.php' => [
        'test' => 'tests/Integration/StudioSponsorshipMySqlRecoveryTest.php',
        'scenarios' => ['Retained rows survive interrupted creation, missing indexes, replay and application rollback.'],
    ],
    '2026_11_22_110100_create_studio_briefs.php' => [
        'test' => 'tests/Integration/StudioSponsorshipMySqlRecoveryTest.php',
        'scenarios' => ['Retained rows survive interrupted creation, missing indexes, replay and application rollback.'],
    ],
    '2026_11_21_220000_create_watershed_registration.php' => [
        'test' => 'tests/Integration/WatershedMySqlMigrationRecoveryTest.php',
        'scenarios' => ['retained terms and signed records survive interruption before trailing delivery/import tables, repeated recovery and non-destructive rollback'],
    ],
    '2026_11_18_120000_create_trajectory_allocation_details.php' => [
        'test' => 'tests/Integration/TrajectoryAttributionMySqlRecoveryTest.php',
        'scenarios' => ['encrypted category/program attribution survives creation before trailing indexes, repeated recovery and retained-data rollback; duplicate transaction/revision/line and incompatible named indexes reject without replacing source or historical allocations'],
    ],
    '2026_11_16_170000_add_event_customer_anchor_presence_indexes.php' => [
        'test' => 'tests/Integration/EventCustomerAnchorMySqlRecoveryTest.php',
        'scenarios' => ['original customer source rows survive column-only and partially indexed DDL, retry and app rollback; exact generated path literals, invisible columns and visible full BTREE definitions reject drift; JSON null and typed residual comparison semantics remain unchanged'],
    ],
    '2026_11_16_030000_add_indexed_event_content_hashes.php' => [
        'test' => 'tests/Integration/EventContentHashMySqlRecoveryTest.php',
        'scenarios' => ['original Square and canonical identity rows survive virtual-column-only and partially indexed DDL; immutable generated expressions and named index definitions reject incompatible retries; direct content changes, original ids and timestamps remain detectable without reading source JSON'],
    ],
    '2026_11_15_160000_create_team_event_performance_facts.php' => [
        'test' => 'tests/Integration/EventPerformanceMySqlRecoveryTest.php',
        'scenarios' => ['encrypted dimensional facts survive table creation before named unique/date/group indexes, replay and non-destructive rollback; original keys reject duplicates'],
    ],
    '2026_11_11_190000_create_rental_workspaces.php' => [
        'test' => 'tests/Integration/RentalWorkspaceMySqlRecoveryTest.php',
        'scenarios' => ['property rows retained before event table creation', 'event rows retained before request/version indexes; replay and competing claims serialize on real MySQL'],
    ],
    '2026_11_08_190000_add_team_file_event_targets.php' => [
        'test' => 'tests/Integration/TeamFileEventTargetsMySqlRecoveryTest.php',
        'scenarios' => ['legacy task uploads survive partial target column creation, trailing index repair, retry and non-destructive rollback; explicit event targets retain their reserved non-task namespace'],
    ],
    '2026_11_06_220000_create_customer_account_fences.php' => [
        'test' => 'tests/Integration/CustomerAccountFenceMySqlRecoveryTest.php',
        'scenarios' => ['durable tenant row survives missing primary key repair, retry and rollback'],
    ],
    '2026_11_05_140000_create_stockist_locator_tables.php' => [
        'test' => 'tests/Integration/StockistLocatorMySqlRecoveryTest.php',
        'scenarios' => ['retained settings before location-table creation, replay and code rollback preserve source and published snapshots; duplicate store/source keys are rejected'],
    ],
    '2026_10_30_230000_create_subscription_member_votes.php' => [
        'test' => 'tests/Integration/SubscriptionMemberVotesMySqlRecoveryTest.php',
        'scenarios' => ['accepted encrypted ballots survive bare-table/missing-constraint/completed-DDL recovery and code rollback; composite tenant ownership rejects foreign votes; incompatible named indexes stop without replacing evidence'],
    ],
    '2026_10_30_220000_create_subscription_billing_ledger.php' => [
        'test' => 'tests/Integration/SubscriptionBillingLedgerMySqlRecoveryTest.php',
        'scenarios' => ['encrypted mandates and original provider requests retained across parent-only creation, missing named constraints and repeated recovery; composite tenant ownership rejects foreign cycles; changed indexes stop without deleting evidence; code rollback preserves all billing history'],
    ],
    '2026_11_03_100000_create_website_shop_pay_connections_table.php' => [
        'test' => 'tests/Integration/WebsiteShopPayMySqlRecoveryTest.php',
        'scenarios' => ['encrypted merchant retained before missing unique index repair and rollback; altered index rejected'],
    ],
    '2026_11_03_100100_create_website_shop_pay_attempts_table.php' => [
        'test' => 'tests/Integration/WebsiteShopPayMySqlRecoveryTest.php',
        'scenarios' => ['encrypted original attempt retained before missing named indexes; replay and rollback preserve evidence; duplicate source rejected'],
    ],
    '2026_11_01_170000_create_pos_birthday_annual_holds.php' => [
        'test' => 'tests/Integration/PosBirthdayAnnualHoldMySqlRecoveryTest.php',
        'scenarios' => ['held annual evidence survives missing indexes, repeated recovery and rollback; duplicate and altered indexes fail closed'],
    ],
    '2026_11_01_140000_create_pos_shopify_discount_publications.php' => [
        'test' => 'tests/Integration/PosShopifyDiscountMySqlRecoveryTest.php',
        'scenarios' => ['uncertain publication evidence survives missing unique-index repair, replay and rollback; duplicate and changed indexes are rejected'],
    ],
    '2026_11_01_150000_create_pos_birthday_cycle_fences.php' => [
        'test' => 'tests/Integration/PosBirthdayMySqlRecoveryTest.php',
        'scenarios' => ['retained annual claim before authorization table creation, replay and non-destructive rollback; changed annual uniqueness fails closed'],
    ],
    '2026_11_01_160000_add_pos_reward_authorization_terms.php' => [
        'test' => 'tests/Integration/PosCandleCashMySqlRecoveryTest.php',
        'scenarios' => ['retained frozen cap survives interrupted authorization-column creation, replay and non-destructive rollback'],
    ],
    '2026_11_01_130000_create_pos_payment_start_claims.php' => [
        'test' => 'tests/Integration/PosCandleCashMySqlRecoveryTest.php',
        'scenarios' => ['starting claim retained before trailing index creation and rollback; duplicate and altered indexes rejected'],
    ],
    '2026_11_01_120000_create_pos_reward_authorizations.php' => [
        'test' => 'tests/Integration/PosCandleCashMySqlRecoveryTest.php',
        'scenarios' => ['bound proof retained before trailing index creation and rollback; duplicate token and altered indexes rejected'],
    ],
    '2026_11_01_110000_create_pos_candle_cash_reservations.php' => [
        'test' => 'tests/Integration/PosCandleCashMySqlRecoveryTest.php',
        'scenarios' => ['held redemption evidence retained before trailing index creation and rollback; duplicate sales and altered indexes rejected'],
    ],
    '2026_11_01_100000_create_tenant_commerce_rule_sets.php' => [
        'test' => 'tests/Integration/CommerceRuleSetMySqlRecoveryTest.php',
        'scenarios' => ['replayed atomic table creation and non-destructive rollback retain tenant rules and reject duplicate tenants'],
    ],
    '2026_10_31_190000_create_finished_goods_stock_tables.php' => [
        'test' => 'tests/Integration/StockMySqlRecoveryTest.php',
        'scenarios' => ['retained stock before trailing receipt-association DDL and named index replay; altered index rejected; non-destructive rollback'],
    ],
    '2026_10_24_010000_create_pos_live_tables.php' => [
        'test' => 'tests/Integration/PosLiveMySqlRecoveryTest.php',
        'scenarios' => ['retained encrypted unknown payment before trailing table and every named index; changed index and duplicate source claim fail without deleting evidence; rollback retains all tables'],
    ],
    '2026_10_24_020000_install_pos_schema.php' => [
        'test' => 'tests/Integration/PosLiveMySqlRecoveryTest.php',
        'scenarios' => ['checksum-pinned Enterprise POS schema replay and non-destructive rollback preserve original payment evidence without importing retail records'],
    ],
    '2026_10_22_190100_create_payment_core_quotes_table.php' => [
        'test' => 'tests/Integration/PaymentsCoreQuotesMySqlRecoveryTest.php',
        'scenarios' => ['encrypted immutable quote rows survive interrupted named-index repair and completed DDL replay', 'duplicate request evidence and changed named index definitions stop without deleting evidence'],
    ],
    '2026_10_22_190000_create_payment_core_journal_tables.php' => [
        'test' => 'tests/Integration/PaymentsCoreMySqlRecoveryTest.php',
        'scenarios' => ['retained admission and binding rows before operation/event tables', 'retained encrypted operations and events before indexes and foreign keys', 'duplicate and cross-tenant retained rows are rejected without rewriting evidence'],
    ],
    '2026_10_29_150000_create_team_search_index.php' => [
        'test' => 'tests/Integration/TeamSearchMySqlRecoveryTest.php',
        'scenarios' => ['encrypted documents and checkpoints survive missing terms table', 'named lookup and document indexes recover without replacing rows', 'completed DDL replay remains idempotent'],
    ],
    '2026_10_28_223000_add_field_material_review_idempotency.php' => [
        'test' => 'tests/Integration/FieldMaterialReviewMySqlRecoveryTest.php',
        'scenarios' => ['the idempotency UUID column and unique tenant/user index recover independently after partial DDL and repeated execution preserves requests'],
    ],
    '2026_10_28_210000_create_birthday_cycle_coverage.php' => [
        'test' => 'tests/Integration/BirthdayClubMySqlRecoveryTest.php',
        'scenarios' => ['retained coverage before unique-index DDL, repeated recovery and code rollback preserve annual evidence; real concurrent issuance shares one entitlement'],
    ],
    '2026_10_27_223000_create_subscription_pilot_execution.php' => [
        'test' => 'tests/Integration/SubscriptionPilotExecutionMySqlRecoveryTest.php',
        'scenarios' => ['encrypted authorizations and frozen provider requests survive parent-only creation, missing constraints, repeated recovery and code rollback; composite tenant ownership rejects foreign cycles; changed indexes fail without deleting evidence'],
    ],
    '2026_10_27_220000_create_wholesale_label_library.php' => [
        'test' => 'tests/Integration/WholesaleLabelsMySqlRecoveryTest.php',
        'scenarios' => ['retained private artwork before assignments/events creation', 'request deduplication index missing after partial DDL', 'replayed completed migration preserves originals and receipts'],
    ],
    '2026_10_27_210000_create_subscription_pilot_evidence.php' => [
        'test' => 'tests/Integration/SubscriptionPilotMySqlRecoveryTest.php',
        'scenarios' => ['encrypted member retained before event creation and trailing named constraints; repeated recovery preserves payments; composite tenant ownership rejects foreign members; conflicting indexes stop without deleting evidence'],
    ],
    '2026_10_22_000700_create_enterprise_service_proposals.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['checksum-pinned proposal schema repairs missing named comment index and version constraint while preserving encrypted publication and comment evidence; code rollback retains all five tables'],
    ],
    '2026_10_22_190000_add_private_voice_retention.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['retained encrypted voice and metering rows survive partial expiry column and named index creation; repeated recovery and code rollback preserve evidence'],
    ],
    '2026_10_22_000600_add_private_voice_retention.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['isolated runtime expiry column and named indexes recover independently without content or accounting loss'],
    ],
    '2026_10_22_000500_create_enterprise_client_silo.php' => [
        'test' => 'tests/Integration/EnterpriseClientProvisioningMySqlTest.php',
        'scenarios' => ['retained encrypted client receipt and native department survive missing unique indexes; repeated recovery and down preserve data; independent first-claim processes serialize behind the real database lock without creating access'],
    ],
    '2026_10_22_000400_create_enterprise_mailboxes.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['encrypted existing mailbox and domain proof survive missing grant table and named index/foreign-key repair; replay creates no accounts credentials or grants'],
    ],
    '2026_10_21_000100_create_enterprise_identity.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['identity tables and rows retained before named unique keys and membership foreign-key repair; replay never creates memberships'],
    ],
    '2026_10_21_000200_create_enterprise_access_profiles.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['retained profiles and identity survive missing module state table; replay never bootstraps profiles or entitlements'],
    ],
    '2026_10_21_000300_create_enterprise_shared_work_schema.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['pinned shared schema repairs missing operation/file tables and project/record indexes while retaining native work evidence'],
    ],
    '2026_11_08_000800_add_enterprise_file_targets.php' => [
        'test' => 'tests/Integration/EnterpriseMySqlMigrationRecoveryTest.php',
        'scenarios' => ['checksum-pinned typed file target upgrade repairs partial columns and missing named index; legacy task default and original upload evidence survive replay and non-destructive code rollback'],
    ],
    '2026_10_22_150000_create_service_proposal_tables.php' => [
        'test' => 'tests/Integration/ServiceProposalMySqlRecoveryTest.php',
        'scenarios' => ['retained encrypted client/catalog/draft/version/request/comment evidence before named index and foreign-key DDL', 'repeated completed DDL before migration bookkeeping', 'publication replay unique index recovered without replacing tokens'],
    ],
    '2026_10_20_200000_create_platform_email_deliveries.php' => [
        'test' => 'tests/Integration/PlatformMailMySqlRecoveryTest.php',
        'scenarios' => ['encrypted MIME retained before child table creation', 'recipient, unknown claim and event hashes retained before every named index and parent constraint', 'completed DDL replay before migration bookkeeping', 'duplicate identities or changed named constraints stop without deleting evidence'],
    ],
    '2026_10_20_140000_add_marketplace_markets_and_reporting.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['market, participation, encrypted maker details and storefront sharing survive partial table/index repair'],
    ],
    '2026_10_20_130000_add_native_marketplace_store.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['native merchant and payment evidence survive interrupted table, nullable-column, and named-index repair'],
    ],
    '2026_10_20_120000_create_marketplace_tables.php' => [
        'test' => 'tests/Integration/MarketplaceMySqlRecoveryTest.php',
        'scenarios' => ['early tables retained before trailing marketplace tables', 'all tables retained without named indexes', 'encrypted order and webhook sentinels survive repeated repair', 'conflicting unique data stops without deleting evidence'],
    ],
    '2026_10_20_020000_create_website_discounts.php' => [
        'test' => 'tests/Integration/WebsiteDiscountMySqlRecoveryTest.php',
        'scenarios' => ['discount columns and saved rows retained before unique/site indexes and foreign keys; completed DDL replayed before migration bookkeeping'],
    ],

    '2026_10_20_010000_create_team_operations_tables.php' => [
        'test' => 'tests/Integration/TeamWorkMySqlMigrationRecoveryTest.php',
        'scenarios' => ['areas and encrypted records retained before remaining operation tables', 'retained tables missing named uniqueness/feed indexes', 'repeat completed DDL before migration bookkeeping'],
    ],
    '2026_10_19_010000_create_team_user_connections.php' => [
        'test' => 'tests/Integration/TeamWorkMySqlMigrationRecoveryTest.php',
        'scenarios' => ['connection table and encrypted rows retained before unique index', 'repeat after completed DDL before migration bookkeeping'],
    ],
    '2026_10_17_040000_create_team_file_uploads.php' => [
        'test' => 'tests/Integration/TeamWorkMySqlMigrationRecoveryTest.php',
        'scenarios' => ['upload table retained before chunks', 'upload uniqueness or chunk primary key missing'],
    ],
    '2026_10_17_010000_create_team_work_tables.php' => [
        'test' => 'tests/Integration/TeamWorkMySqlMigrationRecoveryTest.php',
        'scenarios' => ['early tables retained before later tables', 'retained table missing task index or member primary key'],
    ],
    '2026_10_17_020000_create_team_inbox_table.php' => [
        'test' => 'tests/Integration/TeamWorkMySqlMigrationRecoveryTest.php',
        'scenarios' => ['Inbox table retained before event uniqueness and recipient index'],
    ],
    '2026_10_17_030000_create_team_work_versions_table.php' => [
        'test' => 'tests/Integration/TeamWorkMySqlMigrationRecoveryTest.php',
        'scenarios' => ['native version table retained before composite primary key'],
    ],
    '2026_10_16_120000_create_subscription_recharge_evidence.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['early connection retained before trailing tables', 'bare tables and encrypted evidence retained before every named index and foreign key', 'partial constraints repaired repeatedly without changing accepted generations', 'wrong-tenant and wrong-connection credential and operation parents rejected', 'duplicate generation or request and orphan scope fail without deleting evidence', 'same-named changed index or referential action fails closed', 'concurrent operation UUID dedupe with recovered fenced lease and immutable request replay'],
    ],
    '2026_10_16_000000_create_ai_branch_accounts.php' => [
        'test' => 'tests/Integration/AiBranchMySqlMigrationRecoveryTest.php',
        'scenarios' => ['completed table and encrypted sentinel retained before migration bookkeeping'],
    ],
    '2026_10_16_000001_create_ai_branch_conversations.php' => [
        'test' => 'tests/Integration/AiBranchMySqlMigrationRecoveryTest.php',
        'scenarios' => ['completed table and encrypted sentinel retained before migration bookkeeping'],
    ],
    '2026_10_16_000002_create_ai_branch_memories.php' => [
        'test' => 'tests/Integration/AiBranchMySqlMigrationRecoveryTest.php',
        'scenarios' => ['completed table and encrypted sentinel retained before migration bookkeeping'],
    ],
    '2026_10_16_000003_create_ai_branch_actions.php' => [
        'test' => 'tests/Integration/AiBranchMySqlMigrationRecoveryTest.php',
        'scenarios' => ['completed table and encrypted sentinel retained before migration bookkeeping'],
    ],
    '2026_10_15_235000_create_subscription_provider_evidence.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['early installation retained before trailing tables', 'all-column bare tables with encrypted sentinel before every FK/index', 'partial constraints repaired twice with unchanged evidence and uint64 precision', 'conflicting duplicates or orphan scope fails without deleting evidence', 'same-named changed referential action fails closed', 'concurrent UUID and delivery dedupe with lost scalar after-commit dispatch remains recoverable'],
    ],
    '2026_10_15_220000_reconcile_reviewed_schema_drift.php' => [
        'test' => 'tests/Integration/ReviewedSchemaDriftRecoveryTest.php',
        'scenarios' => ['exact observed production DDL with historical rows and unowned development notes', 'earlier repairs retained before missing unique and foreign key repair', 'archival column retained after an atomic delivery-reference copy rolls back', 'conflicting evidence and unrelated duplicate/orphan conflicts stop before DDL', 'clean and observed schemas converge without production name or column-order rewrites'],
    ],
    '2026_10_15_230000_create_website_catalog_source_mappings.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['bare native catalog source table and encrypted sentinel retained before every named FK/index ALTER', 'earlier source mapping keys retained before trailing index repair'],
    ],
    '2026_10_15_210000_create_website_order_notifications.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['bare native notification table and encrypted sentinel retained before every named FK/index ALTER', 'earlier native notification constraints retained before final index repair'],
    ],
    '2026_10_13_220000_create_soccer_workspace.php' => [
        'test' => 'tests/Integration/SoccerMySqlMigrationRecoveryTest.php',
        'scenarios' => ['family and season tables retained before remaining soccer tables'],
    ],
    '2026_10_06_170000_create_tenant_mailboxes.php' => [
        'test' => 'tests/Integration/TenantMailMySqlMigrationRecoveryTest.php',
        'scenarios' => ['domain, mailbox, and grant tables retained before message table creation'],
    ],
    '2026_10_02_190000_repair_fundraiser_encrypted_column_storage.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first encrypted fundraiser field converted before the remaining fields'],
    ],
    '2026_10_02_120000_repair_website_encrypted_column_storage.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first encrypted Website column converted before the remaining JSON columns'],
    ],
    '2026_11_18_030000_make_trajectory_source_identity_exact.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['account identity collation committed before transaction and pending identity conversion; reviewed allocations retained'],
    ],
    '2026_11_18_051000_create_trajectory_assistant_and_alerts.php' => [
        'test' => 'tests/Integration/TrajectoryAssistantAlertsMySqlRecoveryTest.php',
        'scenarios' => ['each complete assistant, preference, subscription and expense-inbox table retained with private sentinel evidence before the next table DDL'],
    ],
    '2026_09_14_120000_create_trajectory_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['finance account tables retained before notification and valuation tables'],
    ],
    '2026_03_12_090000_add_marketing_groups_and_addresses.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['earlier marketing tables retained before import-row table creation'],
    ],
    '2026_03_16_090000_create_customer_external_profiles_table.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['clean retry after MySQL rejects an over-wide composite key'],
    ],
    '2026_03_19_090000_create_marketing_message_group_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['message-group table retained before member-table creation'],
    ],
    '2026_03_30_100000_create_tenant_rewards_editor_isolation_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['earlier reward settings tables retained before reward overrides'],
    ],
    '2026_07_20_230000_create_tenant_billing_refunds_table.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['clean retry after MySQL rejects the table identifier'],
    ],
    '2026_07_24_120000_add_workflow_studio_v2_foundation.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['partial additive columns and indexes', 'trailing table not created'],
    ],
    '2026_07_27_180000_create_website_commerce_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['reservation table retained before foreign keys and indexes'],
    ],
    '2026_07_27_181000_repair_partial_website_commerce_schema.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['repair is safe after the original migration resumes'],
    ],
    '2026_08_07_180000_create_customer_loop_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first table retained', 'second table retained without trailing index'],
    ],
    '2026_08_07_190000_add_commerce_operations_and_shipping_foundation.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first table retained', 'shipping-rate table retained before named foreign key'],
    ],
    '2026_08_11_120000_create_wholesale_email_messenger_drafts_table.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['draft table retained before a migration retry'],
    ],
    '2026_08_13_150000_add_completion_state_to_modern_forestry_mobile_bag_snapshots.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first completion-state column retained before the second column is added'],
    ],
    '2026_08_13_160000_create_field_workforce_and_fleet_tracking_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['workforce settings table retained before shifts, correction requests, and fleet location tables'],
    ],
    '2026_08_19_140000_create_modern_forestry_fundraiser_invoice_preparation_tables.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['encrypted fundraiser order table retained before accounting-review package table creation'],
    ],
    '2026_08_20_120000_add_reporting_destination_fields_to_orders_table.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first reporting destination column retained before trailing delivery-address columns'],
    ],
    '2026_08_24_120000_add_archival_to_marketing_profiles.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['archival column retained before Laravel records the migration batch'],
    ],
    '2026_08_25_150000_add_job_update_sms_setting_to_field_service_reminder_settings.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['job-update SMS setting column retained before Laravel records the migration batch'],
    ],
    '2026_09_03_150000_add_quickbooks_source_to_customer_equipment.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['QuickBooks equipment source columns retained before unique index creation'],
    ],
    '2026_09_03_200000_add_requester_to_field_service_materials.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['requester column retained before its index and foreign key are added'],
    ],
    '2026_09_03_201000_add_time_hours_reporting_index.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['incomplete time-session source columns skipped safely and reporting index retained before Laravel records the migration batch'],
    ],
    '2026_09_05_180000_create_field_service_crew_statuses_table.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['crew-status table retained before the shared tenant AI usage ledger is created'],
    ],
    '2026_09_05_210000_add_owner_approval_to_fleet_tracking_settings.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['first owner-approval column retained before the remaining approval fields and foreign key'],
    ],
    '2026_09_21_210000_create_website_collections.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['collection table retained before membership table creation'],
    ],
    '2026_09_30_180000_add_quickbooks_delivery_to_fundraiser_invoice_packages.php' => [
        'test' => 'tests/Integration/WorkflowStudioMySqlMigrationRecoveryTest.php',
        'scenarios' => ['partial QuickBooks delivery columns retained before the remaining columns and unique index'],
    ],
    '2026_10_04_220000_create_highlevel_fleet_tables.php' => [
        'test' => 'tests/Integration/HighLevelFleetMySqlMigrationRecoveryTest.php',
        'scenarios' => ['authorization table retained before installation tables', 'device connection column retained before its index'],
    ],
    '2026_10_08_000000_create_fleet_operation_records.php' => [
        'test' => 'tests/Integration/FleetOperationsMySqlMigrationRecoveryTest.php',
        'scenarios' => ['operation table retained before Laravel records the migration batch'],
    ],
    '2026_10_16_100000_create_marketing_brand_knowledge_versions.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100001_create_marketing_reply_policies.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100002_create_marketing_social_posts.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100003_create_marketing_social_publications.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100004_create_marketing_assistant_turns.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100005_create_marketing_audience_permissions.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100006_create_marketing_automation_enrollments.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100007_create_marketing_delivery_authorizations.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100008_create_marketing_delivery_attempts.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100009_create_marketing_conversation_controls.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_16_100010_create_marketing_social_account_bindings.php' => [
        'test' => 'tests/Integration/MarketingDeskMySqlRecoveryTest.php',
        'scenarios' => ['table retained before tenant and unique indexes; completed DDL and saved rows retained before migration bookkeeping'],
    ],
    '2026_10_21_160000_create_pos_simulation_tables.php' => [
        'test' => 'tests/Integration/PointOfSaleMySqlRecoveryTest.php',
        'scenarios' => ['register table retained before remaining POS tables', 'all POS table rows retained before index and foreign-key DDL'],
    ],
];
