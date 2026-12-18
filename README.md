# teyvatgo
A fictional travel agency website that offers tours across all 7 nations of Teyvat.

## Accounts and role-based login

For a fresh database, import `teyvat-go.sql`. For an existing database, run
`customer-auth-migration.sql` to add customer accounts, then run
`director-portal-migration.sql` to add booking references, payment deadlines,
package inventory, add-ons, and passenger records. The migrations preserve
existing bookings; legacy bookings are not treated as inventory reservations.

The shared login accepts customer and Director accounts and routes each role to its
appropriate area. Director accounts open the protected `director-dashboard.php`
landing page, with links to booking management, package/slot inventory, and
passenger records. New customer reservations are saved as pending bookings with
an invoice reference and a 24-hour payment deadline. Staff accounts are not
currently enabled for sign-in.
