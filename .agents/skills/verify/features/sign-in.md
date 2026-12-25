# Sign-in

Sign-in is by invitation. The shared account proves who the player is, and a row in `users` with that account's ID lets them in.

## Sub-features

- Signed-out visitors are sent to the login page.
- An invited player lands on the dashboard and sees their own profile.
- A valid account without an invitation is turned away.
- Signing out ends the session.

## How to get to it (user POV)

Open the site and choose **Sign in with Sidequest**. **Profile** and **Sign out** are in the top menu.

## Driving it with Playwright CLI

Preconditions: baseline only.

1. Open a private page signed out. Expect `/login`.

   ```sh
   quiet goto "$URL/bracket"; pw --raw eval location.pathname
   ```

2. Sign in as a person nobody invited. Expect `Ask the operator for a Better Bracket invitation.`, still on `/login`.

   ```sh
   sql "UPDATE users SET auth_sub='someone-else' WHERE id=1"
   quiet click "getByRole('link', { name: 'Sign in with Sidequest' })"; says '[role=alert]'; pw --raw eval location.pathname
   ```

3. Invite them and sign in. Expect `/dashboard`, then `Fixture Player`, `fixture@example.test` and member number 1 on the profile.

   ```sh
   sql "UPDATE users SET auth_sub='player' WHERE id=1"
   quiet click "getByRole('link', { name: 'Sign in with Sidequest' })"; pw --raw eval location.pathname
   quiet goto "$URL/profile"; says .profile-card; pw screenshot --filename=profile.png > /dev/null
   ```

4. Sign out, then go back to the profile. Expect `/login` twice. Sign in again for the next feature.

   ```sh
   quiet click "getByRole('button', { name: 'Sign out' })"; pw --raw eval location.pathname
   quiet goto "$URL/profile"; pw --raw eval location.pathname
   quiet click "getByRole('link', { name: 'Sign in with Sidequest' })"; pw --raw eval location.pathname
   ```

5. Send a callback nobody asked for. Expect `303` or `302` to `/login`, never a session.

   ```sh
   curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' "$URL/api/auth/callback/sidequest?code=x&state=y"
   ```

## Gotchas

- The offline provider always signs in as `player`. To act as an uninvited person, change the row, not the provider.
- It serves plain HTTP, so it turns off the Secure cookie flag. Production keeps it.
