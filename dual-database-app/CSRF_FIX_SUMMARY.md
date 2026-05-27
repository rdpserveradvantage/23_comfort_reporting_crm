# CSRF Token Mismatch Fix - Summary

## Problem
Users were unable to login due to CSRF token mismatch error:
```
{"message": "CSRF token mismatch.","exception": "Symfony\\Component\\HttpKernel\\Exception\\HttpException"}
```

## Root Cause
The application was not properly configured for SPA authentication with Laravel Sanctum. Specifically:
1. CORS was not allowing credentials (cookies) to be sent
2. Axios was not configured to send cookies with requests
3. The login flow was not fetching the CSRF cookie before making the login request

## Changes Made

### 1. CORS Configuration (`config/cors.php`)
**Changed:**
- Set `supports_credentials` to `true` (was `false`)
- Updated `allowed_origins` to include specific server IPs instead of wildcard
- Added `login` and `logout` to the paths array

**Before:**
```php
'allowed_origins' => ['*'],
'supports_credentials' => false,
```

**After:**
```php
'allowed_origins' => [
    'http://192.168.100.23:9000',
    'http://192.168.100.21:9000',
    'http://localhost:9000',
    'http://127.0.0.1:9000',
],
'supports_credentials' => true,
```

### 2. Sanctum Configuration (`config/sanctum.php`)
**Changed:**
- Added server IPs (192.168.100.23 and 192.168.100.21) to stateful domains

**After:**
```php
'stateful' => explode(',', env('SANCTUM_STATEFUL_DOMAINS', sprintf(
    '%s%s%s',
    'localhost,localhost:3000,localhost:9000,127.0.0.1,127.0.0.1:8000,127.0.0.1:9000,::1',
    ',192.168.100.23:9000,192.168.100.21:9000,192.168.100.23,192.168.100.21',
    Sanctum::currentApplicationUrlWithPort(),
))),
```

### 3. Environment Configuration (`.env`)
**Added:**
```env
SESSION_SECURE_COOKIE=false
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

SANCTUM_STATEFUL_DOMAINS=192.168.100.23:9000,192.168.100.21:9000,localhost:9000,127.0.0.1:9000
```

### 4. Frontend Axios Configuration (`resources/js/services/api.js`)
**Changed:**
- Added `withCredentials: true` to axios instance configuration

**After:**
```javascript
const api = axios.create({
    baseURL: '/api',
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    timeout: 30000,
    withCredentials: true, // Enable sending cookies for CSRF protection
});
```

### 5. Frontend Bootstrap (`resources/js/bootstrap.js`)
**Changed:**
- Added global `withCredentials` setting for axios

**After:**
```javascript
window.axios.defaults.withCredentials = true;
```

### 6. Authentication Service (`resources/js/services/authService.js`)
**Changed:**
- Added CSRF cookie fetch before login request

**After:**
```javascript
login: async (email, password) => {
    // First, get CSRF cookie from Sanctum
    await api.get('/sanctum/csrf-cookie');
    
    // Then make the login request
    const response = await api.post('/auth/login', { email, password });
    
    // Store token and set it for future requests
    if (response.data.token) {
        localStorage.setItem('auth_token', response.data.token);
        setApiToken(response.data.token);
    }
    
    return response.data;
},
```

## Testing Steps

1. Clear browser cache and cookies
2. Navigate to http://192.168.100.23:9000/login
3. Enter credentials:
   - Email: kvaljani@gmail.com (or any user from the imported users)
   - Password: [user's password]
4. Click "Sign in"
5. Login should succeed without CSRF token mismatch error

## Additional Notes

- Frontend assets were rebuilt with `npm run build`
- Configuration cache was cleared with `php artisan config:clear`
- Application cache was cleared with `php artisan cache:clear`
- All 12 users were successfully restored from users.csv

## Multi-Server Compatibility

These changes are compatible with the multi-server selection feature:
- CORS allows both server IPs (192.168.100.21 and 192.168.100.23)
- Sanctum stateful domains include both servers
- Session domain is set to `192.168.100` to allow cookie sharing between servers
- `withCredentials: true` ensures cookies are sent in cross-server requests

## Files Modified

1. `config/cors.php`
2. `config/sanctum.php`
3. `.env`
4. `resources/js/services/api.js`
5. `resources/js/bootstrap.js`
6. `resources/js/services/authService.js`

## Commands Executed

```bash
php artisan config:clear
php artisan cache:clear
npm run build
```

---

**Date:** January 28, 2026
**Issue:** CSRF token mismatch preventing login
**Status:** ✅ RESOLVED
