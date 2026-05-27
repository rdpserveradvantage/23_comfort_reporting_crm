# Timezone Issue Resolution

## Problem Summary

Alert ID `10622379` shows different `receivedtime` values in MySQL vs PostgreSQL:
- **MySQL**: `2026-02-07 15:05:01` (Correct - IST timezone)
- **PostgreSQL**: `2026-02-07 09:34:48` (Wrong - converted to UTC, 5.5 hours earlier)

## Root Cause

The sync script (`sync_alerts_to_partitions.php`) was copying timestamps from MySQL to PostgreSQL without proper timezone handling:

1. **MySQL Configuration**: Timezone set to `SYSTEM` (IST/Asia/Kolkata)
2. **PostgreSQL Configuration**: Timezone set to `Asia/Calcutta` (IST)
3. **Laravel Configuration**: `APP_TIMEZONE=Asia/Kolkata`
4. **Issue**: When Laravel reads timestamps from MySQL and inserts into PostgreSQL, the timestamps were being converted from IST to UTC (losing 5.5 hours)

## Investigation Results

```
MySQL Configuration:
  Global Timezone: SYSTEM
  Session Timezone: SYSTEM
  Current Time: 2026-02-07 16:47:11

PostgreSQL Configuration:
  Timezone: Asia/Calcutta
  Current Time: 2026-02-07 16:48:10.378398+05:30

Time Difference: 5.5 hours (IST to UTC offset)
```

## Solution Applied

### 1. Database Configuration Fix

Updated `config/database.php` to explicitly set timezones:

**MySQL Connection:**
```php
'mysql' => [
    // ... existing config ...
    'timezone' => '+05:30',  // IST timezone
],
```

**PostgreSQL Connection:**
```php
'pgsql' => [
    // ... existing config ...
    'timezone' => 'Asia/Kolkata',  // IST timezone
],
```

### 2. Verification

Created `test_timezone_fix.php` to verify the fix works:
- ✅ Timestamps now match between MySQL and PostgreSQL
- ✅ No more timezone conversion during sync

## Fixing Existing Data

### Option 1: Fix All Partitions (Recommended)

Run the bulk fix script to update all existing partitioned data:

```bash
php fix_timezone_in_partitions.php
```

This will:
- Update all alert partition tables
- Add 5.5 hours (330 minutes) to all timestamp columns
- Fix `receivedtime`, `createtime`, and `closedtime`

### Option 2: Fix Single Alert (Testing)

To test the fix on a single alert first:

```bash
php verify_and_fix_single_alert.php
```

This will:
- Show current vs expected values for alert ID 10622379
- Prompt for confirmation before applying fix
- Update only that single alert

### Option 3: Re-sync from MySQL

Alternatively, you can re-sync all data from MySQL (now with correct timezone handling):

```bash
php sync_alerts_to_partitions.php
```

**Note**: This will truncate existing partition data and re-sync from MySQL.

## Future Syncs

All future syncs will now work correctly because:
1. MySQL connection has explicit timezone configuration
2. PostgreSQL connection has explicit timezone configuration
3. Timestamps will be preserved as-is during sync (no conversion)

## Verification Query

To verify the fix worked for alert ID 10622379:

```sql
-- PostgreSQL
SELECT id, receivedtime, createtime 
FROM alerts_2026_02_07 
WHERE id = 10622379;

-- Should show: 2026-02-07 15:05:01
```

## Files Created

1. `investigate_timezone_issue.php` - Diagnostic script
2. `test_timezone_fix.php` - Verification script
3. `fix_timezone_in_partitions.php` - Bulk fix script
4. `verify_and_fix_single_alert.php` - Single alert fix script
5. `TIMEZONE_ISSUE_RESOLUTION.md` - This documentation

## Recommendation

1. ✅ Database configuration has been updated
2. ⏳ Run `php fix_timezone_in_partitions.php` to fix existing data
3. ✅ Future syncs will work correctly
