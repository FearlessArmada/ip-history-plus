# IP History Logs + Privacy Shield (MyBB 1.8)

An IP history logger in the style of "User IP History Logs", plus a **privacy shield**: selected users and usergroups (e.g. Administrators) never have their real IP address written anywhere in the MyBB database, and their existing IP records are wiped.

## Features

**IP history (like User IP History Logs)**
- Records a history row whenever a logged-in member browses with a new IP address, or with a new IP *or* user agent (configurable). The latest row's hit counter and "last seen" time are updated otherwise.
- Each row has: user, IP, user agent, the first page seen on that IP, hits, first seen and last seen.
- ACP → Tools & Maintenance → **IP History Logs**: filter by username, IP (full, wildcard `203.0.113.*` or CIDR `203.0.113.0/24`), user agent text or page text. Sort and paginate. Click an IP to see everyone who used it.
- Purge one user's history or all history. Delete single rows.
- Optional pruning of rows older than N days (scheduled task).
- Cloudflare support: reads `CF-Connecting-IP`, and by default trusts it only when the request really comes from a Cloudflare edge IP, so visitors can't spoof it.
- Admin permission "Can view and manage IP history logs?" (Users & Groups → Admin Permissions → Tools & Maintenance).
- Works on MySQL/MariaDB, PostgreSQL and SQLite.

**Privacy shield (the extra feature)**
- Settings: *Privacy shield: usergroups* (default: Administrators) and *Privacy shield: individual user IDs*.
- For shielded users, MyBB's own `get_ip()` returns `0.0.0.0`. Every IP MyBB writes comes from that function, so `0.0.0.0` is stored everywhere instead of the real IP. The plugin identifies the user from their verified login cookie *before* MyBB starts the session, so the real IP is never written, not even for one request.
- At login, it also cleans the guest session the user had just before logging in.
- **Wipes old logs**: every stored IP of shielded users is replaced with `0.0.0.0`, and their IP history is deleted. Affected columns: `users.regip`, `users.lastip`, `posts`, `privatemessages` (sent), `threadratings`, `pollvotes`, `searchlog`, `adminlog`, `moderatorlog`, `maillogs`, `sessions`, `adminsessions`. This happens:
  - when the plugin is activated,
  - right after you save the plugin settings (for example, after adding a new user ID),
  - hourly via the scheduled task, as a safety net,
  - on demand: ACP → IP History Logs → Privacy Shield → *Wipe now*.
  
  Turn off *Wipe old IP records automatically* if you only want to stop new logging.
- Other plugins can clean their own tables by hooking `iphistoryplus_scrub_users`, which receives `array('uids' => [...])`.

## Install

1. Upload the contents of `Upload/` to your forum root. It contains:
   - `inc/plugins/iphistoryplus.php`
   - `inc/tasks/iphistoryplus.php`
   - `admin/modules/tools/iphistoryplus.php`
   - `inc/languages/english/iphistoryplus.lang.php`
   - `inc/languages/english/admin/iphistoryplus.lang.php`
   
   If you renamed your `admin` folder, put the module file in your renamed folder.
2. ACP → Configuration → Plugins → **Install & Activate**.
   ⚠ Activation immediately wipes the stored IPs of Administrators (the default shielded group).
3. ACP → Configuration → Settings → **IP History Logs + Privacy Shield**: choose shielded groups and user IDs, and set the logging mode.
4. Make sure your admin account has the new permission (Users & Groups → Admin Permissions).

## Limits and notes

- **Wiping cannot be undone.** Back up your database first if you might need those IPs later.
- IP bans don't apply to shielded users, because their IP is always `0.0.0.0`. ACP IP-segment checks still work, because the value stays the same.
- If you remove someone from the shield, only their future activity is logged. Their old IPs are gone.
- Activity *before* a user logs in (a guest search, for example) can't be linked to them. The login-time cleanup and the hourly task cover their session. Guest-only records without a user ID (such as guest search logs) are not touched.
- `spamlog` is not wiped: its rows record blocked *registration attempts* that only match a username or email, not activity by the account.
- The shield covers the database only. Your web server's access logs, PHP error logs and any reverse proxy still see the real IP.
- The Cloudflare IP list is built in (from cloudflare.com/ips). If Cloudflare adds ranges, update `iphistoryplus_cloudflare_ranges()` or turn off the verify setting, but only if your origin accepts traffic from Cloudflare alone.

## Uninstall

ACP → Plugins → Uninstall. This removes the history table, settings and task. Wiped IPs are not restored.
