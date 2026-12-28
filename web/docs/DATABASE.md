# Veritabanı

Bu doküman **veritabanı şemasından otomatik üretilir** (`php artisan park:db-docs`); elle düzenlemeyin.

- Tablo sayısı: **38**
- Yabancı anahtar sayısı: **80** (silme kuralı çoğunlukla `RESTRICT`: bağlı kaydı olan satır silinemez)
- Para tutarları tam sayı **kuruş**, zamanlar **UTC** olarak saklanır.
- Eşzamanlılık ve bütünlük kuralları (çift rezervasyon, çift ödeme, çift giriş) satır kilitleri ve benzersiz indekslerle veritabanı düzeyinde korunur.

## İlişki diyagramı

```mermaid
erDiagram
    users ||--o{ account_activations : "user_id"
    businesses |o--o{ audit_logs : "business_id"
    users |o--o{ audit_logs : "user_id"
    users ||--o{ authorized_pickups : "user_id"
    vehicles |o--o{ authorized_pickups : "vehicle_id"
    businesses ||--o{ blocked_plates : "business_id"
    users ||--o{ blocked_plates : "created_by_id"
    parking_lots |o--o{ blocked_plates : "last_seen_lot_id"
    users |o--o{ businesses : "reviewed_by_id"
    campaigns ||--o{ campaign_parking_lot : "campaign_id"
    parking_lots ||--o{ campaign_parking_lot : "parking_lot_id"
    businesses ||--o{ campaigns : "business_id"
    users ||--o{ campaigns : "created_by_id"
    feedback_tickets ||--o{ feedback_messages : "ticket_id"
    users ||--o{ feedback_messages : "user_id"
    businesses |o--o{ feedback_tickets : "business_id"
    users ||--o{ feedback_tickets : "user_id"
    users ||--o{ login_devices : "user_id"
    businesses ||--o{ lot_closures : "business_id"
    users |o--o{ lot_closures : "cancelled_by_id"
    users |o--o{ lot_closures : "created_by_id"
    parking_lots ||--o{ lot_closures : "parking_lot_id"
    businesses ||--o{ lot_working_hours : "business_id"
    parking_lots ||--o{ lot_working_hours : "parking_lot_id"
    users ||--o{ notification_preferences : "user_id"
    users ||--o{ one_time_tokens : "user_id"
    parking_lots ||--o{ parking_lot_user : "parking_lot_id"
    users ||--o{ parking_lot_user : "user_id"
    businesses ||--o{ parking_lots : "business_id"
    businesses ||--o{ parking_sessions : "business_id"
    campaigns |o--o{ parking_sessions : "campaign_id"
    users |o--o{ parking_sessions : "entry_by_id"
    users |o--o{ parking_sessions : "exit_by_id"
    parking_lots ||--o{ parking_sessions : "parking_lot_id"
    parking_spots ||--o{ parking_sessions : "parking_spot_id"
    reservations |o--o{ parking_sessions : "reservation_id"
    subscriptions |o--o{ parking_sessions : "subscription_id"
    tariffs ||--o{ parking_sessions : "tariff_id"
    businesses ||--o{ parking_spots : "business_id"
    parking_lots ||--o{ parking_spots : "parking_lot_id"
    businesses ||--o{ payment_adjustments : "business_id"
    users ||--o{ payment_adjustments : "created_by_id"
    parking_lots ||--o{ payment_adjustments : "parking_lot_id"
    parking_sessions ||--o{ payment_adjustments : "parking_session_id"
    session_corrections ||--o{ payment_adjustments : "session_correction_id"
    businesses ||--o{ payments : "business_id"
    users |o--o{ payments : "cancelled_by_id"
    users |o--o{ payments : "created_by_id"
    parking_lots ||--o{ payments : "parking_lot_id"
    parking_sessions ||--o{ payments : "parking_session_id"
    businesses ||--o{ reservations : "business_id"
    users |o--o{ reservations : "cancelled_by_id"
    parking_lots ||--o{ reservations : "parking_lot_id"
    parking_spots ||--o{ reservations : "parking_spot_id"
    users ||--o{ reservations : "user_id"
    vehicles ||--o{ reservations : "vehicle_id"
    businesses ||--o{ session_corrections : "business_id"
    users ||--o{ session_corrections : "created_by_id"
    parking_lots ||--o{ session_corrections : "parking_lot_id"
    parking_sessions ||--o{ session_corrections : "parking_session_id"
    users ||--o{ staff_permissions : "user_id"
    businesses ||--o{ subscription_refunds : "business_id"
    users |o--o{ subscription_refunds : "completed_by_id"
    users ||--o{ subscription_refunds : "created_by_id"
    parking_lots ||--o{ subscription_refunds : "parking_lot_id"
    subscriptions ||--o{ subscription_refunds : "subscription_id"
    businesses ||--o{ subscriptions : "business_id"
    users |o--o{ subscriptions : "cancelled_by_id"
    users |o--o{ subscriptions : "created_by_id"
    parking_lots ||--o{ subscriptions : "parking_lot_id"
    parking_spots |o--o{ subscriptions : "parking_spot_id"
    tariffs ||--o{ subscriptions : "tariff_id"
    users ||--o{ subscriptions : "user_id"
    vehicles ||--o{ subscriptions : "vehicle_id"
    businesses ||--o{ tariffs : "business_id"
    users |o--o{ tariffs : "created_by_id"
    parking_lots ||--o{ tariffs : "parking_lot_id"
    users ||--o{ user_notifications : "user_id"
    businesses |o--o{ users : "business_id"
    users ||--o{ vehicles : "user_id"
```

## Tablolar

### `account_activations`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `token_hash` | `varchar(64)` | hayır |  | benzersiz |
| `expires_at` | `timestamp` | hayır |  |  |
| `used_at` | `timestamp` | evet |  |  |
| `created_at` | `timestamp` | hayır | `CURRENT_TIMESTAMP` |  |

**İndeksler**

- `account_activations_token_hash_unique` (benzersiz): `token_hash`
- `account_activations_user_id_foreign` (indeks): `user_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: CASCADE)

### `audit_logs`

> Denetim kaydı: eklenir, değiştirilemez ve silinemez.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | evet |  | indeksli |
| `user_id` | `bigint unsigned` | evet |  | indeksli |
| `action` | `varchar(100)` | hayır |  | indeksli |
| `subject_type` | `varchar(255)` | evet |  | indeksli |
| `subject_id` | `bigint unsigned` | evet |  |  |
| `metadata` | `json` | evet |  |  |
| `ip_address` | `varchar(45)` | evet |  |  |
| `created_at` | `timestamp` | hayır | `CURRENT_TIMESTAMP` |  |

**İndeksler**

- `audit_logs_action_index` (indeks): `action`
- `audit_logs_business_id_created_at_index` (indeks): `business_id`, `created_at`
- `audit_logs_subject_type_subject_id_index` (indeks): `subject_type`, `subject_id`
- `audit_logs_user_id_foreign` (indeks): `user_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: SET NULL)
- `user_id` → `users.id` (silme: SET NULL)

### `authorized_pickups`

> Teslim yetkilileri: iptal edilir (revoked_at), silinmez.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `vehicle_id` | `bigint unsigned` | evet |  | indeksli |
| `name` | `varchar(120)` | hayır |  |  |
| `phone` | `varchar(20)` | evet |  |  |
| `relation` | `varchar(60)` | evet |  |  |
| `valid_until` | `timestamp` | evet |  |  |
| `revoked_at` | `timestamp` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `authorized_pickups_user_id_revoked_at_index` (indeks): `user_id`, `revoked_at`
- `authorized_pickups_vehicle_id_foreign` (indeks): `vehicle_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: RESTRICT)
- `vehicle_id` → `vehicles.id` (silme: RESTRICT)

### `blocked_plates`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `plate` | `varchar(12)` | hayır |  |  |
| `reason` | `varchar(200)` | hayır |  |  |
| `created_by_id` | `bigint unsigned` | hayır |  | indeksli |
| `last_seen_at` | `datetime` | evet |  |  |
| `last_seen_lot_id` | `bigint unsigned` | evet |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `blocked_plates_business_id_plate_unique` (benzersiz): `business_id`, `plate`
- `blocked_plates_created_by_id_foreign` (indeks): `created_by_id`
- `blocked_plates_last_seen_lot_id_foreign` (indeks): `last_seen_lot_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `created_by_id` → `users.id` (silme: RESTRICT)
- `last_seen_lot_id` → `parking_lots.id` (silme: SET NULL)

### `businesses`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `name` | `varchar(255)` | hayır |  |  |
| `slug` | `varchar(255)` | hayır |  | benzersiz |
| `status` | `varchar(20)` | hayır | `active` | indeksli |
| `company_type` | `varchar(20)` | evet |  |  |
| `tax_office` | `varchar(100)` | evet |  |  |
| `tax_number` | `varchar(11)` | evet |  | indeksli |
| `phone` | `varchar(20)` | evet |  |  |
| `phone_verified_at` | `datetime` | evet |  |  |
| `email` | `varchar(190)` | evet |  |  |
| `city` | `varchar(40)` | evet |  |  |
| `district` | `varchar(60)` | evet |  |  |
| `address` | `varchar(255)` | evet |  |  |
| `reviewed_at` | `datetime` | evet |  |  |
| `reviewed_by_id` | `bigint unsigned` | evet |  | indeksli |
| `review_note` | `varchar(500)` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `businesses_reviewed_by_id_foreign` (indeks): `reviewed_by_id`
- `businesses_slug_unique` (benzersiz): `slug`
- `businesses_status_index` (indeks): `status`
- `businesses_tax_number_index` (indeks): `tax_number`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `reviewed_by_id` → `users.id` (silme: SET NULL)

### `cache`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `key` | `varchar(255)` | hayır |  | birincil |
| `value` | `mediumtext` | hayır |  |  |
| `expiration` | `bigint` | hayır |  | indeksli |

**İndeksler**

- `cache_expiration_index` (indeks): `expiration`
- `PRIMARY` (benzersiz): `key`

### `cache_locks`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `key` | `varchar(255)` | hayır |  | birincil |
| `owner` | `varchar(255)` | hayır |  |  |
| `expiration` | `bigint` | hayır |  | indeksli |

**İndeksler**

- `cache_locks_expiration_index` (indeks): `expiration`
- `PRIMARY` (benzersiz): `key`

### `campaign_parking_lot`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `campaign_id` | `bigint unsigned` | hayır |  | birincil |
| `parking_lot_id` | `bigint unsigned` | hayır |  | birincil |

**İndeksler**

- `campaign_parking_lot_parking_lot_id_foreign` (indeks): `parking_lot_id`
- `PRIMARY` (benzersiz): `campaign_id`, `parking_lot_id`

**Yabancı anahtarlar**

- `campaign_id` → `campaigns.id` (silme: CASCADE)
- `parking_lot_id` → `parking_lots.id` (silme: CASCADE)

### `campaigns`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `name` | `varchar(80)` | hayır |  |  |
| `discount_type` | `varchar(10)` | hayır |  |  |
| `discount_value` | `int unsigned` | hayır |  |  |
| `audience` | `varchar(20)` | hayır | `all` |  |
| `min_minutes` | `int unsigned` | hayır | `0` |  |
| `weekdays` | `json` | evet |  |  |
| `starts_at` | `datetime` | hayır |  |  |
| `ends_at` | `datetime` | hayır |  |  |
| `paused_at` | `datetime` | evet |  |  |
| `created_by_id` | `bigint unsigned` | hayır |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `campaigns_business_id_ends_at_index` (indeks): `business_id`, `ends_at`
- `campaigns_created_by_id_foreign` (indeks): `created_by_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `created_by_id` → `users.id` (silme: RESTRICT)

### `failed_jobs`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `uuid` | `varchar(255)` | hayır |  | benzersiz |
| `connection` | `varchar(255)` | hayır |  | indeksli |
| `queue` | `varchar(255)` | hayır |  |  |
| `payload` | `longtext` | hayır |  |  |
| `exception` | `longtext` | hayır |  |  |
| `failed_at` | `timestamp` | hayır | `CURRENT_TIMESTAMP` |  |

**İndeksler**

- `failed_jobs_connection_queue_failed_at_index` (indeks): `connection`, `queue`, `failed_at`
- `failed_jobs_uuid_unique` (benzersiz): `uuid`
- `PRIMARY` (benzersiz): `id`

### `feedback_messages`

> Geri bildirim mesajları: değiştirilemez ve silinemez.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `ticket_id` | `bigint unsigned` | hayır |  | indeksli |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `body` | `text` | hayır |  |  |
| `is_internal` | `tinyint(1)` | hayır | `0` |  |
| `created_at` | `timestamp` | evet |  |  |

**İndeksler**

- `feedback_messages_ticket_id_id_index` (indeks): `ticket_id`, `id`
- `feedback_messages_user_id_foreign` (indeks): `user_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `ticket_id` → `feedback_tickets.id` (silme: RESTRICT)
- `user_id` → `users.id` (silme: RESTRICT)

### `feedback_tickets`

> Geri bildirim kayıtları silinemez.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `business_id` | `bigint unsigned` | evet |  | indeksli |
| `type` | `varchar(12)` | hayır |  |  |
| `subject` | `varchar(150)` | hayır |  |  |
| `status` | `varchar(12)` | hayır | `new` | indeksli |
| `priority` | `varchar(8)` | hayır | `normal` |  |
| `context` | `varchar(255)` | evet |  |  |
| `submitter_unread` | `tinyint(1)` | hayır | `0` |  |
| `resolved_at` | `timestamp` | evet |  |  |
| `last_activity_at` | `timestamp` | hayır |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `feedback_tickets_business_id_foreign` (indeks): `business_id`
- `feedback_tickets_status_last_activity_at_index` (indeks): `status`, `last_activity_at`
- `feedback_tickets_user_id_last_activity_at_index` (indeks): `user_id`, `last_activity_at`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `user_id` → `users.id` (silme: RESTRICT)

### `job_batches`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `varchar(255)` | hayır |  | birincil |
| `name` | `varchar(255)` | hayır |  |  |
| `total_jobs` | `int` | hayır |  |  |
| `pending_jobs` | `int` | hayır |  |  |
| `failed_jobs` | `int` | hayır |  |  |
| `failed_job_ids` | `longtext` | hayır |  |  |
| `options` | `mediumtext` | evet |  |  |
| `cancelled_at` | `int` | evet |  |  |
| `created_at` | `int` | hayır |  |  |
| `finished_at` | `int` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`

### `jobs`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `queue` | `varchar(255)` | hayır |  | indeksli |
| `payload` | `longtext` | hayır |  |  |
| `attempts` | `smallint unsigned` | hayır |  |  |
| `reserved_at` | `int unsigned` | evet |  |  |
| `available_at` | `int unsigned` | hayır |  |  |
| `created_at` | `int unsigned` | hayır |  |  |

**İndeksler**

- `jobs_queue_index` (indeks): `queue`
- `PRIMARY` (benzersiz): `id`

### `login_devices`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `fingerprint` | `varchar(64)` | hayır |  |  |
| `label` | `varchar(120)` | hayır |  |  |
| `ip_address` | `varchar(45)` | evet |  |  |
| `first_seen_at` | `timestamp` | hayır |  |  |
| `last_seen_at` | `timestamp` | hayır |  |  |

**İndeksler**

- `login_devices_user_id_fingerprint_unique` (benzersiz): `user_id`, `fingerprint`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: RESTRICT)

### `lot_closures`

> Geçici kapanışlar silinmez; iptal edilir.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `starts_at` | `datetime` | hayır |  |  |
| `ends_at` | `datetime` | hayır |  |  |
| `reason` | `varchar(255)` | evet |  |  |
| `created_by_id` | `bigint unsigned` | evet |  | indeksli |
| `cancelled_at` | `datetime` | evet |  |  |
| `cancelled_by_id` | `bigint unsigned` | evet |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `lot_closures_business_id_foreign` (indeks): `business_id`
- `lot_closures_cancelled_by_id_foreign` (indeks): `cancelled_by_id`
- `lot_closures_created_by_id_foreign` (indeks): `created_by_id`
- `lot_closures_parking_lot_id_starts_at_ends_at_index` (indeks): `parking_lot_id`, `starts_at`, `ends_at`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `cancelled_by_id` → `users.id` (silme: SET NULL)
- `created_by_id` → `users.id` (silme: SET NULL)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)

### `lot_working_hours`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `weekday` | `tinyint unsigned` | hayır |  |  |
| `status` | `varchar(12)` | hayır |  |  |
| `opens_minute` | `smallint unsigned` | evet |  |  |
| `closes_minute` | `smallint unsigned` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `lot_working_hours_business_id_foreign` (indeks): `business_id`
- `lot_working_hours_parking_lot_id_weekday_unique` (benzersiz): `parking_lot_id`, `weekday`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)

### `migrations`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `int unsigned` | hayır |  | birincil (otomatik artan) |
| `migration` | `varchar(255)` | hayır |  |  |
| `batch` | `int` | hayır |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`

### `notification_preferences`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `category` | `varchar(30)` | hayır |  |  |
| `email` | `tinyint(1)` | hayır | `1` |  |
| `in_app` | `tinyint(1)` | hayır | `1` |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `notification_preferences_user_id_category_unique` (benzersiz): `user_id`, `category`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: RESTRICT)

### `one_time_tokens`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `purpose` | `varchar(32)` | hayır |  |  |
| `token_hash` | `varchar(64)` | hayır |  | benzersiz |
| `expires_at` | `timestamp` | hayır |  |  |
| `used_at` | `timestamp` | evet |  |  |
| `created_at` | `timestamp` | hayır | `CURRENT_TIMESTAMP` |  |

**İndeksler**

- `one_time_tokens_token_hash_unique` (benzersiz): `token_hash`
- `one_time_tokens_user_id_purpose_index` (indeks): `user_id`, `purpose`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: CASCADE)

### `parking_lot_user`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `parking_lot_user_parking_lot_id_user_id_unique` (benzersiz): `parking_lot_id`, `user_id`
- `parking_lot_user_user_id_foreign` (indeks): `user_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `parking_lot_id` → `parking_lots.id` (silme: CASCADE)
- `user_id` → `users.id` (silme: CASCADE)

### `parking_lots`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `name` | `varchar(255)` | hayır |  |  |
| `address` | `text` | evet |  |  |
| `status` | `varchar(20)` | hayır | `active` | indeksli |
| `reservation_mode` | `varchar(16)` | hayır | `flexible` |  |
| `min_duration_minutes` | `smallint unsigned` | hayır | `30` |  |
| `max_duration_minutes` | `int unsigned` | hayır | `1440` |  |
| `fixed_durations` | `json` | evet |  |  |
| `grace_minutes` | `smallint unsigned` | hayır | `15` |  |
| `cancellation_cutoff_minutes` | `int unsigned` | hayır | `60` |  |
| `max_advance_days` | `smallint unsigned` | hayır | `30` |  |
| `allow_walk_ins` | `tinyint(1)` | hayır | `1` |  |
| `subscription_model` | `varchar(16)` | evet |  |  |
| `working_hours_mode` | `varchar(8)` | hayır | `always` |  |
| `subscription_refund_mode` | `varchar(16)` | hayır | `fixed_percent` |  |
| `subscription_refund_percent` | `tinyint unsigned` | hayır | `100` |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |
| `handover_mode` | `varchar(10)` | hayır | `off` |  |

**İndeksler**

- `parking_lots_business_id_name_unique` (benzersiz): `business_id`, `name`
- `parking_lots_status_index` (indeks): `status`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)

### `parking_sessions`

> Park işlemleri silinemez. Aynı yerde / aynı plakada tek aktif işlem benzersiz indeksle garanti edilir.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_spot_id` | `bigint unsigned` | hayır |  | indeksli |
| `reservation_id` | `bigint unsigned` | evet |  | benzersiz |
| `subscription_id` | `bigint unsigned` | evet |  | indeksli |
| `subscription_covered_until` | `datetime` | evet |  |  |
| `plate` | `varchar(10)` | hayır |  |  |
| `tariff_id` | `bigint unsigned` | hayır |  | indeksli |
| `tariff_terms` | `json` | hayır |  |  |
| `campaign_offers` | `json` | evet |  |  |
| `campaign_id` | `bigint unsigned` | evet |  | indeksli |
| `discount_kurus` | `int unsigned` | hayır | `0` |  |
| `status` | `varchar(16)` | hayır |  |  |
| `entry_at` | `datetime` | hayır |  |  |
| `entry_by_id` | `bigint unsigned` | evet |  | indeksli |
| `exit_at` | `datetime` | evet |  |  |
| `exit_by_id` | `bigint unsigned` | evet |  | indeksli |
| `duration_seconds` | `bigint unsigned` | evet |  |  |
| `fee_kurus` | `bigint unsigned` | evet |  |  |
| `billed_until` | `datetime` | evet |  |  |
| `fee_breakdown` | `json` | evet |  |  |
| `checkout_at` | `datetime` | evet |  |  |
| `checkout_fee_kurus` | `bigint unsigned` | evet |  |  |
| `checkout_breakdown` | `json` | evet |  |  |
| `active_spot_id` | `bigint unsigned` | evet |  | benzersiz |
| `active_plate` | `varchar(10)` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |
| `vehicle_brand` | `varchar(60)` | evet |  |  |
| `vehicle_model` | `varchar(60)` | evet |  |  |
| `vehicle_color` | `varchar(40)` | evet |  |  |
| `drop_off_name` | `varchar(120)` | evet |  |  |
| `drop_off_phone` | `varchar(20)` | evet |  |  |
| `pickup_code_hash` | `varchar(64)` | evet |  |  |
| `pickup_attempts` | `tinyint unsigned` | hayır | `0` |  |
| `handover_type` | `varchar(16)` | evet |  |  |
| `pickup_name` | `varchar(120)` | evet |  |  |
| `pickup_phone` | `varchar(20)` | evet |  |  |
| `pickup_relation` | `varchar(60)` | evet |  |  |
| `handover_reason` | `varchar(255)` | evet |  |  |
| `handover_id_checked` | `tinyint(1)` | evet |  |  |

**İndeksler**

- `parking_sessions_active_spot_id_unique` (benzersiz): `active_spot_id`
- `parking_sessions_business_id_active_plate_unique` (benzersiz): `business_id`, `active_plate`
- `parking_sessions_business_id_entry_at_index` (indeks): `business_id`, `entry_at`
- `parking_sessions_campaign_id_foreign` (indeks): `campaign_id`
- `parking_sessions_entry_by_id_foreign` (indeks): `entry_by_id`
- `parking_sessions_exit_by_id_foreign` (indeks): `exit_by_id`
- `parking_sessions_parking_lot_id_plate_index` (indeks): `parking_lot_id`, `plate`
- `parking_sessions_parking_lot_id_status_index` (indeks): `parking_lot_id`, `status`
- `parking_sessions_parking_spot_id_foreign` (indeks): `parking_spot_id`
- `parking_sessions_reservation_id_unique` (benzersiz): `reservation_id`
- `parking_sessions_subscription_id_foreign` (indeks): `subscription_id`
- `parking_sessions_tariff_id_foreign` (indeks): `tariff_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `campaign_id` → `campaigns.id` (silme: RESTRICT)
- `entry_by_id` → `users.id` (silme: SET NULL)
- `exit_by_id` → `users.id` (silme: SET NULL)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `parking_spot_id` → `parking_spots.id` (silme: RESTRICT)
- `reservation_id` → `reservations.id` (silme: RESTRICT)
- `subscription_id` → `subscriptions.id` (silme: RESTRICT)
- `tariff_id` → `tariffs.id` (silme: RESTRICT)

### `parking_spots`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `code` | `varchar(16)` | hayır |  |  |
| `status` | `varchar(20)` | hayır | `available` | indeksli |
| `grid_row` | `smallint unsigned` | evet |  |  |
| `grid_col` | `smallint unsigned` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `parking_spots_business_id_foreign` (indeks): `business_id`
- `parking_spots_parking_lot_id_code_unique` (benzersiz): `parking_lot_id`, `code`
- `parking_spots_parking_lot_id_grid_row_grid_col_unique` (benzersiz): `parking_lot_id`, `grid_row`, `grid_col`
- `parking_spots_status_index` (indeks): `status`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)

### `password_reset_tokens`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `email` | `varchar(255)` | hayır |  | birincil |
| `token` | `varchar(255)` | hayır |  |  |
| `created_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `email`

### `payment_adjustments`

> Para defteri: düzeltmelerin nakit/kart etkisi (işaretli tutar); değiştirilemez ve silinemez.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_session_id` | `bigint unsigned` | hayır |  | indeksli |
| `session_correction_id` | `bigint unsigned` | hayır |  | indeksli |
| `method` | `varchar(8)` | hayır |  |  |
| `amount_kurus` | `bigint` | hayır |  |  |
| `reason` | `varchar(255)` | hayır |  |  |
| `created_by_id` | `bigint unsigned` | hayır |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |

**İndeksler**

- `payment_adjustments_business_id_created_at_index` (indeks): `business_id`, `created_at`
- `payment_adjustments_created_by_id_foreign` (indeks): `created_by_id`
- `payment_adjustments_parking_lot_id_created_at_index` (indeks): `parking_lot_id`, `created_at`
- `payment_adjustments_parking_session_id_foreign` (indeks): `parking_session_id`
- `payment_adjustments_session_correction_id_foreign` (indeks): `session_correction_id`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `created_by_id` → `users.id` (silme: RESTRICT)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `parking_session_id` → `parking_sessions.id` (silme: RESTRICT)
- `session_correction_id` → `session_corrections.id` (silme: RESTRICT)

### `payments`

> Ödemeler silinemez. Bir işlemde tek geçerli ödeme benzersiz indeksle garanti edilir.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_session_id` | `bigint unsigned` | hayır |  | indeksli |
| `amount_kurus` | `bigint unsigned` | hayır |  |  |
| `method` | `varchar(8)` | hayır |  |  |
| `status` | `varchar(12)` | hayır |  | indeksli |
| `created_by_id` | `bigint unsigned` | evet |  | indeksli |
| `paid_at` | `datetime` | evet |  |  |
| `cancelled_at` | `datetime` | evet |  |  |
| `cancelled_by_id` | `bigint unsigned` | evet |  | indeksli |
| `cancel_reason` | `varchar(255)` | evet |  |  |
| `active_session_id` | `bigint unsigned` | evet |  | benzersiz |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `payments_active_session_id_unique` (benzersiz): `active_session_id`
- `payments_business_id_paid_at_index` (indeks): `business_id`, `paid_at`
- `payments_cancelled_by_id_foreign` (indeks): `cancelled_by_id`
- `payments_created_by_id_foreign` (indeks): `created_by_id`
- `payments_parking_lot_id_foreign` (indeks): `parking_lot_id`
- `payments_parking_session_id_status_index` (indeks): `parking_session_id`, `status`
- `payments_status_index` (indeks): `status`
- `PRIMARY` (benzersiz): `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `cancelled_by_id` → `users.id` (silme: SET NULL)
- `created_by_id` → `users.id` (silme: SET NULL)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `parking_session_id` → `parking_sessions.id` (silme: RESTRICT)

### `personal_access_tokens`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `tokenable_type` | `varchar(255)` | hayır |  | indeksli |
| `tokenable_id` | `bigint unsigned` | hayır |  |  |
| `name` | `text` | hayır |  |  |
| `token` | `varchar(64)` | hayır |  | benzersiz |
| `abilities` | `text` | evet |  |  |
| `last_used_at` | `timestamp` | evet |  |  |
| `expires_at` | `timestamp` | evet |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `personal_access_tokens_expires_at_index` (indeks): `expires_at`
- `personal_access_tokens_token_unique` (benzersiz): `token`
- `personal_access_tokens_tokenable_type_tokenable_id_index` (indeks): `tokenable_type`, `tokenable_id`
- `PRIMARY` (benzersiz): `id`

### `reservations`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_spot_id` | `bigint unsigned` | hayır |  | indeksli |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `vehicle_id` | `bigint unsigned` | hayır |  | indeksli |
| `plate` | `varchar(10)` | hayır |  |  |
| `starts_at` | `datetime` | hayır |  |  |
| `ends_at` | `datetime` | hayır |  |  |
| `status` | `varchar(20)` | hayır |  | indeksli |
| `hold_expires_at` | `datetime` | evet |  |  |
| `cancelled_at` | `datetime` | evet |  |  |
| `cancelled_by_id` | `bigint unsigned` | evet |  | indeksli |
| `cancel_reason` | `varchar(255)` | evet |  |  |
| `qr_token` | `text` | evet |  |  |
| `qr_token_hash` | `varchar(64)` | evet |  | benzersiz |
| `qr_used_at` | `datetime` | evet |  |  |
| `no_show_at` | `datetime` | evet |  |  |
| `no_show_reason` | `varchar(64)` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `reservations_business_id_foreign` (indeks): `business_id`
- `reservations_cancelled_by_id_foreign` (indeks): `cancelled_by_id`
- `reservations_parking_lot_id_starts_at_index` (indeks): `parking_lot_id`, `starts_at`
- `reservations_parking_spot_id_starts_at_ends_at_index` (indeks): `parking_spot_id`, `starts_at`, `ends_at`
- `reservations_qr_token_hash_unique` (benzersiz): `qr_token_hash`
- `reservations_status_index` (indeks): `status`
- `reservations_user_id_status_index` (indeks): `user_id`, `status`
- `reservations_vehicle_id_starts_at_ends_at_index` (indeks): `vehicle_id`, `starts_at`, `ends_at`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `cancelled_by_id` → `users.id` (silme: SET NULL)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `parking_spot_id` → `parking_spots.id` (silme: RESTRICT)
- `user_id` → `users.id` (silme: RESTRICT)
- `vehicle_id` → `vehicles.id` (silme: RESTRICT)

### `session_corrections`

> Tamamlanmış işlem düzeltmeleri: eklenir, değiştirilemez ve silinemez.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_session_id` | `bigint unsigned` | hayır |  | indeksli |
| `type` | `varchar(16)` | hayır |  |  |
| `reason` | `varchar(255)` | hayır |  |  |
| `before` | `json` | hayır |  |  |
| `after` | `json` | hayır |  |  |
| `fee_before_kurus` | `bigint` | evet |  |  |
| `fee_after_kurus` | `bigint` | evet |  |  |
| `delta_kurus` | `bigint` | hayır | `0` |  |
| `settlement_method` | `varchar(8)` | evet |  |  |
| `created_by_id` | `bigint unsigned` | hayır |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `session_corrections_business_id_created_at_index` (indeks): `business_id`, `created_at`
- `session_corrections_created_by_id_foreign` (indeks): `created_by_id`
- `session_corrections_parking_lot_id_foreign` (indeks): `parking_lot_id`
- `session_corrections_parking_session_id_id_index` (indeks): `parking_session_id`, `id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `created_by_id` → `users.id` (silme: RESTRICT)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `parking_session_id` → `parking_sessions.id` (silme: RESTRICT)

### `sessions`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `varchar(255)` | hayır |  | birincil |
| `user_id` | `bigint unsigned` | evet |  | indeksli |
| `ip_address` | `varchar(45)` | evet |  |  |
| `user_agent` | `text` | evet |  |  |
| `payload` | `longtext` | hayır |  |  |
| `last_activity` | `int` | hayır |  | indeksli |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `sessions_last_activity_index` (indeks): `last_activity`
- `sessions_user_id_index` (indeks): `user_id`

### `staff_permissions`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `permission` | `varchar(64)` | hayır |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `staff_permissions_user_id_permission_unique` (benzersiz): `user_id`, `permission`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: CASCADE)

### `subscription_refunds`

> Abonelik iade kararı: tutarlar değişmez; yalnızca bekleyen kayıt "tamamlandı" olabilir.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `subscription_id` | `bigint unsigned` | hayır |  | benzersiz |
| `mode` | `varchar(16)` | hayır |  |  |
| `percent` | `tinyint unsigned` | hayır |  |  |
| `price_kurus` | `bigint` | hayır |  |  |
| `refund_kurus` | `bigint` | hayır |  |  |
| `retained_kurus` | `bigint` | hayır |  |  |
| `sale_method` | `varchar(8)` | hayır |  |  |
| `status` | `varchar(16)` | hayır |  |  |
| `completed_method` | `varchar(8)` | evet |  |  |
| `completed_at` | `timestamp` | evet |  |  |
| `completed_by_id` | `bigint unsigned` | evet |  | indeksli |
| `note` | `varchar(255)` | evet |  |  |
| `created_by_id` | `bigint unsigned` | hayır |  | indeksli |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `subscription_refunds_business_id_status_index` (indeks): `business_id`, `status`
- `subscription_refunds_completed_by_id_foreign` (indeks): `completed_by_id`
- `subscription_refunds_created_by_id_foreign` (indeks): `created_by_id`
- `subscription_refunds_parking_lot_id_created_at_index` (indeks): `parking_lot_id`, `created_at`
- `subscription_refunds_subscription_id_unique` (benzersiz): `subscription_id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `completed_by_id` → `users.id` (silme: RESTRICT)
- `created_by_id` → `users.id` (silme: RESTRICT)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `subscription_id` → `subscriptions.id` (silme: RESTRICT)

### `subscriptions`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `vehicle_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_spot_id` | `bigint unsigned` | evet |  | indeksli |
| `tariff_id` | `bigint unsigned` | hayır |  | indeksli |
| `plate` | `varchar(10)` | hayır |  |  |
| `period` | `varchar(8)` | hayır |  |  |
| `starts_at` | `datetime` | hayır |  |  |
| `ends_at` | `datetime` | hayır |  |  |
| `price_kurus` | `bigint unsigned` | hayır |  |  |
| `payment_method` | `varchar(8)` | hayır |  |  |
| `paid_at` | `datetime` | hayır |  |  |
| `created_by_id` | `bigint unsigned` | evet |  | indeksli |
| `cancelled_at` | `datetime` | evet |  |  |
| `cancelled_by_id` | `bigint unsigned` | evet |  | indeksli |
| `cancel_reason` | `varchar(255)` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `subscriptions_business_id_ends_at_index` (indeks): `business_id`, `ends_at`
- `subscriptions_cancelled_by_id_foreign` (indeks): `cancelled_by_id`
- `subscriptions_created_by_id_foreign` (indeks): `created_by_id`
- `subscriptions_parking_lot_id_plate_starts_at_ends_at_index` (indeks): `parking_lot_id`, `plate`, `starts_at`, `ends_at`
- `subscriptions_parking_spot_id_starts_at_ends_at_index` (indeks): `parking_spot_id`, `starts_at`, `ends_at`
- `subscriptions_tariff_id_foreign` (indeks): `tariff_id`
- `subscriptions_user_id_ends_at_index` (indeks): `user_id`, `ends_at`
- `subscriptions_vehicle_id_foreign` (indeks): `vehicle_id`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `cancelled_by_id` → `users.id` (silme: SET NULL)
- `created_by_id` → `users.id` (silme: SET NULL)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)
- `parking_spot_id` → `parking_spots.id` (silme: RESTRICT)
- `tariff_id` → `tariffs.id` (silme: RESTRICT)
- `user_id` → `users.id` (silme: RESTRICT)
- `vehicle_id` → `vehicles.id` (silme: RESTRICT)

### `tariffs`

> Tarife sürümleri değiştirilemez; yeni tarife yeni sürüm olarak eklenir.

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `business_id` | `bigint unsigned` | hayır |  | indeksli |
| `parking_lot_id` | `bigint unsigned` | hayır |  | indeksli |
| `pricing_model` | `varchar(16)` | hayır |  |  |
| `hourly_rate_kurus` | `bigint unsigned` | evet |  |  |
| `daily_rate_kurus` | `bigint unsigned` | evet |  |  |
| `free_minutes` | `smallint unsigned` | hayır | `0` |  |
| `daily_cap_kurus` | `bigint unsigned` | evet |  |  |
| `subscription_daily_kurus` | `bigint unsigned` | evet |  |  |
| `subscription_weekly_kurus` | `bigint unsigned` | evet |  |  |
| `subscription_monthly_kurus` | `bigint unsigned` | evet |  |  |
| `effective_from` | `datetime` | hayır |  |  |
| `created_by_id` | `bigint unsigned` | evet |  | indeksli |
| `created_at` | `timestamp` | hayır | `CURRENT_TIMESTAMP` |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `tariffs_business_id_foreign` (indeks): `business_id`
- `tariffs_created_by_id_foreign` (indeks): `created_by_id`
- `tariffs_parking_lot_id_effective_from_index` (indeks): `parking_lot_id`, `effective_from`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)
- `created_by_id` → `users.id` (silme: SET NULL)
- `parking_lot_id` → `parking_lots.id` (silme: RESTRICT)

### `user_notifications`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `type` | `varchar(64)` | hayır |  | indeksli |
| `title` | `varchar(150)` | hayır |  |  |
| `body` | `text` | hayır |  |  |
| `data` | `json` | evet |  |  |
| `dedupe_key` | `varchar(150)` | hayır |  |  |
| `read_at` | `datetime` | evet |  |  |
| `created_at` | `timestamp` | hayır | `CURRENT_TIMESTAMP` |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `user_notifications_type_index` (indeks): `type`
- `user_notifications_user_id_dedupe_key_unique` (benzersiz): `user_id`, `dedupe_key`
- `user_notifications_user_id_read_at_id_index` (indeks): `user_id`, `read_at`, `id`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: CASCADE)

### `users`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `name` | `varchar(255)` | hayır |  |  |
| `email` | `varchar(255)` | hayır |  | benzersiz |
| `email_verified_at` | `timestamp` | evet |  |  |
| `password` | `varchar(255)` | hayır |  |  |
| `role` | `varchar(32)` | hayır | `customer` | indeksli |
| `business_id` | `bigint unsigned` | evet |  | indeksli |
| `is_active` | `tinyint(1)` | hayır | `1` |  |
| `anonymized_at` | `timestamp` | evet |  |  |
| `activated_at` | `timestamp` | evet |  |  |
| `two_factor_secret` | `text` | evet |  |  |
| `two_factor_recovery_codes` | `text` | evet |  |  |
| `two_factor_confirmed_at` | `timestamp` | evet |  |  |
| `two_factor_last_counter` | `bigint unsigned` | evet |  |  |
| `remember_token` | `varchar(100)` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `users_business_id_foreign` (indeks): `business_id`
- `users_email_unique` (benzersiz): `email`
- `users_role_index` (indeks): `role`

**Yabancı anahtarlar**

- `business_id` → `businesses.id` (silme: RESTRICT)

### `vehicles`

| Alan | Tür | Boş olabilir | Varsayılan | Anahtar |
|---|---|---|---|---|
| `id` | `bigint unsigned` | hayır |  | birincil (otomatik artan) |
| `user_id` | `bigint unsigned` | hayır |  | indeksli |
| `plate` | `varchar(10)` | hayır |  |  |
| `brand` | `varchar(50)` | evet |  |  |
| `model` | `varchar(50)` | evet |  |  |
| `deleted_at` | `timestamp` | evet |  |  |
| `created_at` | `timestamp` | evet |  |  |
| `updated_at` | `timestamp` | evet |  |  |
| `color` | `varchar(40)` | evet |  |  |

**İndeksler**

- `PRIMARY` (benzersiz): `id`
- `vehicles_user_id_plate_unique` (benzersiz): `user_id`, `plate`

**Yabancı anahtarlar**

- `user_id` → `users.id` (silme: RESTRICT)
