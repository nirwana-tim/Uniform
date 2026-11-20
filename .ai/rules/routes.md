---
paths:
  - 'routes/**'
---

# Routes

## Use isolated named rate limiters instead of numeric throttle:X,Y
Always use named rate limiters registered in AppServiceProvider::configureRateLimiting() (throttle:web, throttle:operational, throttle:heavy-action, throttle:mail-otp, throttle:mail-resend, throttle:auth-login, throttle:password-reset, throttle:auth-sensitive) instead of raw numeric throttle:X,Y. Raw numeric throttle:X,Y shares a single sha1($user->id) cache key across all routes and causes cross-route 429 collisions. Notice throttle:web is already appended to the web middleware group in bootstrap/app.php after StartSession; never re-add throttle:web to route groups.

## Use isolated named rate limiters instead of numeric throttle:X,Y
Always use named rate limiters registered in AppServiceProvider::configureRateLimiting() (throttle:web [auto-splits read 300/min vs write 120/min and returns Limit::none() when a specific throttle:* is on the route], throttle:operational [180/min], throttle:export [60/min for Excel downloads], throttle:heavy-action [30/min], throttle:mail-resend [30/min single email], throttle:mail-bulk [5/min bulk email], throttle:mail-otp [5/min], throttle:auth-login, throttle:password-reset, throttle:auth-sensitive [10/min]) instead of raw numeric throttle:X,Y.
