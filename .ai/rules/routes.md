---
paths:
  - 'routes/**'
---

# Routes

## Use isolated named rate limiters instead of numeric throttle:X,Y
Always use named rate limiters registered in AppServiceProvider::configureRateLimiting() (throttle:web, throttle:operational, throttle:heavy-action, throttle:mail-otp, throttle:mail-resend, throttle:auth-login, throttle:password-reset, throttle:auth-sensitive) instead of raw numeric throttle:X,Y. Raw numeric throttle:X,Y shares a single sha1($user->id) cache key across all routes and causes cross-route 429 collisions. Notice throttle:web is already appended to the web middleware group in bootstrap/app.php after StartSession; never re-add throttle:web to route groups.
