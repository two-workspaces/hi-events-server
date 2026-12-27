# Deploy and Host Hi.Events on Railway

[![Deploy on Railway](https://railway.com/button.svg)](https://railway.com/deploy/hi-events-server?referralCode=sLjDXb&utm_medium=integration&utm_source=button&utm_campaign=hi-events-server)

[Hi.Events](https://github.com/HiEventsDev/hi.events) is an open-source platform for selling tickets and running events. You get event pages, free and paid tickets, promo codes, check-in by QR code, messages to attendees and sales reports. This template runs the official image, pinned to release 2.2.0, with its own Postgres and Redis.

## About Hosting Hi.Events

- **Nobody else can claim it.** Your administrator account exists before the site opens, with a generated password, and sign-up for organizers is closed. Buying a ticket never needs an account.
- **Emails, webhooks and scheduled messages run by themselves.** The queue worker and the scheduler are inside the service, with nothing to set up. Work that is waiting survives a restart, because Redis keeps it on a volume.
- **Your data stays.** Pictures and exports, the database and the queue each have a volume. Postgres and Redis are reachable only inside the project.
- **Updates prepare the database first.** When a newer version of this template is deployed, the tables are upgraded before the site opens.
- **A clear page instead of a crash loop.** If a variable is wrong, a volume is missing or a database doesn't answer, the domain says what to fix.

## Common Use Cases

- Concerts, club nights and festivals with several kinds of tickets
- Conferences, workshops and classes, with questions at checkout
- Free community events that need a guest list and check-in at the door
- An agency or venue that sells tickets for several organizers from one place

## Dependencies for Hi.Events Hosting

- Postgres 17 (included)
- Redis 8.2 (included)

### Deployment Dependencies

- [Hi.Events on GitHub](https://github.com/HiEventsDev/hi.events)
- [Hi.Events documentation](https://hi.events/docs)
- [Template source on GitHub](https://github.com/two-workspaces/hi-events-server)

### Implementation Details

**Before you deploy.** Put your own address in `ADMIN_EMAIL`, and set `DEFAULT_CURRENCY` and `DEFAULT_TIMEZONE`. Each organizer and event can use others later.

**Sign in.** When the deploy is done, open the Hi.Events service's domain and sign in with `ADMIN_EMAIL` and `ADMIN_PASSWORD` from the service's **Variables** tab. Hi.Events then asks for your first organizer and event. A password you change in Hi.Events stays changed. Giving `ADMIN_PASSWORD` a new value and redeploying resets it, which helps if you are locked out.

**Email.** Until you set it up, no email is sent: buyers see their tickets on the order page, but get no copy. Set `MAIL_FROM_ADDRESS` and one of these:

- **Postmark** (works on every Railway plan): `MAIL_MAILER=postmark` and `POSTMARK_TOKEN`.
- **Amazon SES** (works on every Railway plan): `MAIL_MAILER=ses`, and add `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` and `AWS_DEFAULT_REGION`.
- **SMTP** ([Railway allows it on the Pro plan and up](https://docs.railway.com/networking/outbound-networking)): `MAIL_MAILER=smtp`, and add `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_ENCRYPTION`.

Inviting a colleague and resetting a forgotten password both need email.

**Card payments.** Free tickets and payment outside the site, such as at the door or by bank transfer, work without Stripe. For cards, set `STRIPE_PUBLIC_KEY` and `STRIPE_SECRET_KEY`. Then add a webhook in Stripe for `https://your-domain/api/public/webhooks/stripe` with the [events listed in the Hi.Events example settings](https://github.com/HiEventsDev/hi.events/blob/main/docker/all-in-one/.env.example), and put its signing secret in `STRIPE_WEBHOOK_SECRET`.

**Custom domain.** Add it to the Hi.Events service, then set `APP_FRONTEND_URL` to it, such as `https://tickets.example.com`, and redeploy. Ticket links and emails start with it.

**Letting others run events.** Invite people under **Account → Users**. Set `APP_DISABLE_REGISTRATION=false` only if anybody may open an organizer account on your site.

**Order links are private.** Whoever has the link to an order can open its tickets, so treat it like a ticket.

**Paid features.** Reserved seating, the box office and enterprise single sign-on need a [licence from Hi.Events](https://hi.events/licensing) for real events. They stay locked until you add its key as `APP_LICENCE_KEY`. Everything else here is free, with a "Powered by Hi.Events" line in the footer, which their licence requires you to keep.

**Keep the keys.** Save a copy of `APP_KEY` and `JWT_SECRET`. With a new `APP_KEY`, stored secrets such as two-factor codes can't be read.

**Backups.** Use [volume backups](https://docs.railway.com/volumes/backups) for the Postgres and Hi.Events volumes. Take one before an update: Hi.Events can't go back to an older version once the database is upgraded.

**Memory.** The three services together use about 0.35 GB when quiet and 0.45 to 0.6 GB while tickets are selling. Railway charges about $10 per GB a month, so expect roughly $4 to $6. It also runs with each service held to 0.5 GB: in our test, 96 orders in 40 seconds went through without an error.

**Many buyers on one network.** Hi.Events accepts 180 requests and 60 new orders a minute from one internet address. If a crowd buys over the same Wi-Fi, raise `APP_API_RATE_LIMIT_PER_MINUTE` and `APP_PUBLIC_ORDER_RATE_LIMIT_PER_MINUTE` for that day.

## Why Deploy Hi.Events on Railway?

Railway gives Hi.Events an HTTPS address, keeps its databases on a private network and redeploys without losing orders. There is no fee per ticket: you pay for the memory and storage the three services use, and Stripe's own fee if you take cards.

This is an independent community template, not affiliated with Hi.Events Ltd. The wrapper is MIT licensed. Hi.Events is licensed under the AGPL 3.0 with extra terms, and its enterprise files under the [Hi.Events Enterprise Licence](https://github.com/HiEventsDev/hi.events/blob/main/backend/ee/LICENCE).
