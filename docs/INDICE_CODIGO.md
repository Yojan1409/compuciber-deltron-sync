# Índice de módulos y funciones

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

Índice generado del código fuente incluido. Los nombres identifican puntos de entrada internos; no constituyen API pública estable. Consultar la guía técnica para el flujo y los contratos de seguridad.

## `compuciber-deltron-sync.php`

`ccds_register_menu`, `ccds_render_dashboard`, `ccds_register_settings_menu`

## `includes/admin/api-connection-page.php`

`ccds_api_render_page`, `ccds_api_handle_sku_lookup`, `ccds_api_render_sku_card`, `ccds_api_render_reference_stock_audit`, `ccds_api_render_stock_policy_preview`, `ccds_deltron_category_mapping_id`, `ccds_save_deltron_category_map`, `ccds_api_render_category_mapping`, `ccds_api_render_category_feedback`, `ccds_api_render_tax_diagnostic`, `ccds_api_render_woo_price_check`, `ccds_api_tax_matches_simulator_policy`, `ccds_api_render_start_day_probe`, `ccds_api_render_start_day_save_test`, `ccds_api_render_start_day_local_lookup`, `ccds_api_render_daily_preview`, `ccds_api_render_real_test_lookup`, `ccds_api_render_daily_activation`

## `includes/admin/batch-planner-page.php`

`ccds_register_batch_planner_menu`, `ccds_plan_catalog_batches`, `ccds_render_batch_planner_page`

## `includes/admin/catalog-audit-page.php`

`ccds_add_catalog_audit_menu`, `ccds_render_catalog_audit_page`, `ccds_render_mock_dry_run_card`, `ccds_handle_create_mock_drafts`, `ccds_render_mock_draft_card`

## `includes/admin/catalog-category-page.php`

`ccds_catalog_local_category_summary`, `ccds_catalog_category_admin_url`, `ccds_catalog_category_save`, `ccds_catalog_category_bulk_save`, `ccds_catalog_bulk_mapping_plan`, `ccds_catalog_category_manager_render`

## `includes/admin/catalog-manager-page.php`

`ccds_catalog_manager_feedback`, `ccds_catalog_record_admin_event`, `ccds_catalog_manager_redirect`, `ccds_catalog_manager_post`, `ccds_catalog_manager_form_start`, `ccds_catalog_manager_render`

## `includes/admin/category-terms.php`

`ccds_terms_sanitize_rule`, `ccds_terms_resolve`, `ccds_terms_page`

## `includes/admin/commercial-explorer.php`

`ccds_explorer_text`, `ccds_explorer_number`, `ccds_explorer_stock`, `ccds_explorer_stock_label`, `ccds_explorer_cache_key`, `ccds_explorer_cache_detail`, `ccds_explorer_campaign`, `ccds_explorer_get`, `ccds_explorer_select`, `ccds_explorer_filter`, `ccds_explorer_render`

## `includes/admin/dashboard-page.php`

Módulo de integración, vista o registro de hooks.

## `includes/admin/diagnostics-page.php`

`ccds_register_diagnostics_menu`, `ccds_render_diagnostics_page`

## `includes/admin/fiscal-scenarios-page.php`

`ccds_register_fiscal_scenarios_menu`, `ccds_render_fiscal_scenarios_page`

## `includes/admin/history-page.php`

`ccds_add_price_history_menu`, `ccds_save_test_price_snapshot`, `ccds_render_price_history_page`

## `includes/admin/identity-ajax.php`

`ccds_enqueue_identity_script`, `ccds_is_admin_page`, `ccds_ajax_identity_check`

## `includes/admin/margin-rules-page.php`

`ccds_register_margin_rules_menu`, `ccds_handle_margin_rule_post`, `ccds_margin_rule_fields`, `ccds_render_margin_rules_page`

## `includes/admin/point-probe-page.php`

`ccds_point_display_amount`, `ccds_render_point_price_values`, `ccds_render_point_probe`

## `includes/admin/price-preview-page.php`

`ccds_register_price_preview_menu`, `ccds_render_price_preview_page`

## `includes/admin/price-review-page.php`

`ccds_register_price_review_menu`, `ccds_render_price_review_page`

## `includes/admin/promotion-daily-view.php`

`ccds_render_promo_daily_view`

## `includes/admin/promotion-evidence-view.php`

`ccds_render_promo_evidence_table`, `ccds_render_promo_evidence_form`

## `includes/admin/promotion-review-view.php`

`ccds_render_promo_local_review`, `ccds_render_promo_reconciliation`

## `includes/admin/promotions-page.php`

`ccds_api_render_promo_review`

## `includes/admin/quota-preview-page.php`

`ccds_register_quota_preview_menu`, `ccds_render_quota_preview_page`

## `includes/admin/settings-page.php`

`ccds_register_commercial_settings`, `ccds_sanitize_paused`, `ccds_validate_commercial_settings`, `ccds_render_settings_page`, `ccds_stock_policy_draft_catalog`, `ccds_stock_policy_draft_register`, `ccds_stock_policy_draft_validate`, `ccds_stock_policy_draft_form`, `ccds_render_quota_settings`, `ccds_validate_availability_policy`

## `includes/admin/tools-page.php`

`ccds_render_back_to_tools`, `ccds_tools_render`

## `includes/api/catalog-client.php`

`ccds_catalog_get_token`, `ccds_start_day_fetch_payload`, `ccds_start_day_probe`, `ccds_start_day_validate_payload`, `ccds_start_day_prepare_commercial_payload`, `ccds_catalog_request_page`, `ccds_catalog_request_page_once`, `ccds_catalog_download_step`

## `includes/api/connection.php`

`ccds_api_crypt_key`, `ccds_api_encrypt`, `ccds_api_decrypt`, `ccds_api_credentials`, `ccds_api_save_credentials`, `ccds_api_check_connection`, `ccds_api_preview_sku`, `ccds_api_preview_sku_once`

## `includes/api/point-probe.php`

`ccds_point_parameter_allowed`, `ccds_point_price_values`, `ccds_point_probe`

## `includes/api/promotion-review.php`

`ccds_promo_review_price_equal`, `ccds_promo_cost_policy`, `ccds_promo_cost_reference`, `ccds_promo_general_explained`, `ccds_promo_review_type`, `ccds_promo_review_expiry`, `ccds_promo_review_stock`, `ccds_promo_review_catalog`, `ccds_promo_review_simulation`, `ccds_promo_review_local`, `ccds_promo_reconcile`

## `includes/api/promotions.php`

`ccds_classify_promo_price`, `ccds_start_day_promo_summary`, `ccds_promo_shape`, `ccds_promo_id_valid`, `ccds_promo_list_diagnostic`, `ccds_promo_list_sample`, `ccds_promo_global_index`, `ccds_promo_detail_fields`, `ccds_promo_detail_diagnostic`, `ccds_promo_probe`

## `includes/api/quota-policy.php`

`ccds_quota_reference_rules`, `ccds_quota_evaluate_preview`, `ccds_quota_effective_rules`, `ccds_validate_quota_limits`

## `includes/api/request-guard.php`

`ccds_api_guard_table`, `ccds_api_guard_install`, `ccds_api_guard_ready`, `ccds_api_guard_windows`, `ccds_api_guard_check`, `ccds_api_guard_start`, `ccds_api_retry_after_until`, `ccds_api_guard_finish`, `ccds_api_usage_summary`

## `includes/api/start-day-store.php`

`ccds_start_day_runs_table`, `ccds_start_day_items_table`, `ccds_start_day_storage_ready`, `ccds_start_day_install_storage`, `ccds_start_day_save_validated`, `ccds_start_day_latest_ready`, `ccds_api_render_start_day_store_test`, `ccds_start_day_get_ready_item`, `ccds_start_day_get_real_test_item`, `ccds_start_day_ready_guard`, `ccds_start_day_activate_real_test`, `ccds_start_day_activate_real_test_locked`

## `includes/catalog/availability.php`

`ccds_availability_issue`, `ccds_availability_purchasable`, `ccds_availability_cart_check`, `ccds_availability_product_notice`

## `includes/catalog/catalog-store.php`

`ccds_catalog_runs_table`, `ccds_catalog_items_table`, `ccds_catalog_storage_ready`, `ccds_catalog_install`, `ccds_catalog_get_run`, `ccds_catalog_active_run`, `ccds_catalog_pending_run`, `ccds_catalog_new_run`, `ccds_catalog_validate_payload`, `ccds_catalog_save_page`, `ccds_catalog_run_items`, `ccds_catalog_mark_row`, `ccds_catalog_mark_sync_row`, `ccds_catalog_missing_links`

## `includes/catalog/draft-tax.php`

`ccds_draft_tax_target`, `ccds_draft_tax_set_new`, `ccds_draft_tax_candidate`, `ccds_draft_tax_cursor`, `ccds_draft_tax_progress`, `ccds_draft_tax_save_cursor`, `ccds_draft_tax_batch`

## `includes/catalog/identity-messages.php`

`ccds_get_identity_messages`

## `includes/catalog/import-engine.php`

`ccds_catalog_resolve_brand`, `ccds_catalog_clean_description`, `ccds_catalog_item_has_core_fields`, `ccds_catalog_item_from_row`, `ccds_catalog_create_drafts`, `ccds_catalog_draft_batch_limit`, `ccds_catalog_draft_snapshot_guard`, `ccds_catalog_create_drafts_locked`, `ccds_catalog_manual_protection_fields`, `ccds_catalog_save_manual_protections`, `ccds_catalog_on_manual_product_status`, `ccds_catalog_stock_from_item`, `ccds_catalog_stock_diagnostic`, `ccds_catalog_daily_sync_guard`, `ccds_catalog_commercial_snapshot_guard`, `ccds_catalog_preview_daily_for_product`, `ccds_catalog_claim_daily_stock`, `ccds_catalog_sync_linked_row`, `ccds_catalog_acquire_sync_lock`, `ccds_catalog_release_sync_lock`, `ccds_catalog_sync_batch`, `ccds_catalog_sync_batch_locked`

## `includes/catalog/link-preview.php`

`ccds_preview_deltron_link`, `ccds_preview_catalog_sku`, `ccds_preview_catalog_batch`, `ccds_preview_mock_product_lines`, `ccds_find_possible_catalog_matches`

## `includes/catalog/link-registry.php`

`ccds_link_registry_table_name`, `ccds_link_registry_table_exists`, `ccds_maybe_install_link_registry`, `ccds_get_link_registry_status`, `ccds_check_registry_unique_keys`

## `includes/catalog/media-batch.php`

`ccds_media_state`, `ccds_media_cursor`, `ccds_media_write_state`, `ccds_media_begin_scan`, `ccds_media_scan_progress`, `ccds_media_rewind_for_draft`, `ccds_media_auto_allowed`, `ccds_media_batch`, `ccds_media_batch_locked`, `ccds_media_setup_schedule`, `ccds_media_run_auto`

## `includes/catalog/media-import.php`

`ccds_catalog_image_url_info`, `ccds_catalog_main_image_info`, `ccds_catalog_main_image_url`, `ccds_catalog_gallery_urls`, `ccds_media_gallery_complete`, `ccds_media_gallery_state`, `ccds_media_get_product`, `ccds_media_pause_requested`, `ccds_media_attachment`, `ccds_media_process_row`, `ccds_catalog_import_main_image`, `ccds_catalog_import_main_image_locked`

## `includes/catalog/mock-drafts.php`

`ccds_mock_drafts_allowed`, `ccds_create_mock_drafts`

## `includes/catalog/product-identity.php`

`ccds_inspect_product_identity`, `ccds_product_matches_deltron`

## `includes/catalog/product-link-lookup.php`

`ccds_filter_deltron_link_query`, `ccds_find_deltron_linked_product_ids`, `ccds_describe_deltron_sku_links`

## `includes/catalog/stock-commercial.php`

`ccds_lima_warehouse_ids`, `ccds_stock_combined_policy`, `ccds_stock_row_by_id`, `ccds_combined_stock`

## `includes/history/restore.php`

`ccds_restore_price_snapshot`

## `includes/history/snapshots.php`

`ccds_price_history_table`, `ccds_price_history_ready`, `ccds_install_price_history`, `ccds_capture_price_snapshot`, `ccds_get_price_snapshots`, `ccds_audit_history_row`, `ccds_check_snapshot_restore_policy`

## `includes/pricing/margin-resolver.php`

`ccds_resolve_product_margin`

## `includes/pricing/margin-rules.php`

`ccds_get_margin_rules`, `ccds_get_specific_margin_rule`, `ccds_validate_specific_margin`, `ccds_margin_target_exists`, `ccds_change_specific_margin_rule`

## `includes/pricing/price-approval.php`

`ccds_price_approval_candidate`, `ccds_render_price_approval`

## `includes/pricing/price-calculator.php`

`ccds_calculate_price_preview`

## `includes/pricing/price-guard.php`

`ccds_review_price_change`

## `includes/pricing/promotion-cheapest.php`

`ccds_cheapest_campaign`, `ccds_cheapest_price_fields`, `ccds_cheapest_read`, `ccds_cheapest_reference`, `ccds_cheapest_auto_skus`, `ccds_cheapest_discovery_enabled`, `ccds_cheapest_queue_sku_allowed`, `ccds_cheapest_discover`, `ccds_cheapest_auto_enabled`, `ccds_cheapest_auto_allowed`, `ccds_cheapest_execution_authorized`, `ccds_cheapest_auto_detail_allowed`, `ccds_cheapest_global_allowed`, `ccds_cheapest_global_key`, `ccds_cheapest_global_matches`, `ccds_cheapest_global_list`, `ccds_cheapest_api_failure`, `ccds_cheapest_run`, `ccds_cheapest_expire`, `ccds_cheapest_commit`, `ccds_cheapest_queue_next`, `ccds_cheapest_schedule_daily`, `ccds_cheapest_resume_daily`

## `includes/pricing/promotion-daily.php`

`ccds_promo_daily_reference_plan`, `ccds_promo_daily_reference`, `ccds_promo_daily_pilot_terms`, `ccds_promo_daily_pilot`, `ccds_promo_daily_pilot_withdraw`

## `includes/pricing/promotion-evidence.php`

`ccds_promo_ownership_state`, `ccds_promo_stock_coverage`, `ccds_promo_evidence_state`, `ccds_promo_evidence_product`

## `includes/pricing/promotion-executor.php`

`ccds_promo_write_intent`, `ccds_promo_execute_intent`, `ccds_promo_installation_id`, `ccds_promo_admin_enabled`, `ccds_promo_live_execution_available`, `ccds_promo_woo_read`, `ccds_promo_native_expired`, `ccds_promo_woo_preflight`, `ccds_promo_woo_execute`, `ccds_promo_executor_examples`

## `includes/pricing/promotion-lifecycle.php`

`ccds_promo_lifecycle_plan`, `ccds_promo_lifecycle_examples`

## `includes/scheduler/daily-commercial.php`

`ccds_daily_now`, `ccds_daily_lima_now`, `ccds_daily_commercial_allowed`, `ccds_daily_schedule_commercial_retry`, `ccds_daily_prepare_commercial`

## `includes/scheduler/daily.php`

`ccds_catalog_setup_schedule`, `ccds_daily_schedule_catalog_retry`, `ccds_daily_run_catalog_attempt`, `ccds_daily_resume_catalog_retry`

## `includes/scheduler/drafts.php`

`ccds_auto_drafts_allowed`, `ccds_auto_drafts_daily_limit`, `ccds_auto_drafts_date`, `ccds_auto_drafts_queue`, `ccds_daily_prepare_drafts_locked`

## `includes/scheduler/processing.php`

`ccds_catalog_schedule_process_action`, `ccds_catalog_schedule_processing`, `ccds_catalog_record_auto_execution`, `ccds_catalog_save_auto_progress`

## `includes/scheduler/recovery.php`

`ccds_automatic_state`, `ccds_automatic_state_label`, `ccds_automatic_alert`, `ccds_recovery_schedule`, `ccds_recover_automatic_work`


## `includes/admin/help-page.php` (1.0.1)

`ccds_help_route`, `ccds_help_article`, `ccds_help_collection`, `ccds_help_render`. Registra pantalla con capacidad manage_options y assets propios. Lee solo `includes/admin/help/content.json`. `assets/js/help-center.js` gestiona navegación, búsqueda, categorías y paginación del contenido en memoria; `assets/css/help-center.css` define la presentación aislada. No registra endpoints ni tareas.


### 1.1.0

- `includes/scheduler/full-catalog.php`: modo explícito, ventana, identidad, creación, contenido, fiscalidad/precio/stock, imagen, publicación, historial, worker, recuperación.
- `includes/admin/full-catalog-page.php`: configuración, métricas, historial paginado, accesos contextuales y lectura de precios Woo.
- `tests/full-catalog-smoke.php`: prueba de política integral con dobles locales.
