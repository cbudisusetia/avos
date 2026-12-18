# WhatsApp reminders (Cloud API, Meta)

AVOS sends each user one WhatsApp summary per day (08:00 WIB) next to the reminder email.
Until the steps below are done, the driver stays on `log` and nothing is sent.

1. Create or open the Avitek **Meta Business** account (business.facebook.com) and complete **business verification** (company documents: NIB/akta, NPWP, domain avitek.co.id).
2. In **WhatsApp Manager**, add a phone number for AVOS. Use a number that is **not** active in the WhatsApp or WhatsApp Business app.
3. Create a message template, category **Utility**, language **Indonesian (id)**, name `avos_daily_reminder`, body for example:
   `Halo {{1}}, ada {{2}} pengingat AVOS hari ini, antara lain: {{3}}. Buka {{4}}`
4. In **developers.facebook.com**, create an app with the WhatsApp product, then a **System User** with a permanent token (`whatsapp_business_messaging`).
5. On the server, set in `.env`:
   ```
   WHATSAPP_DRIVER=cloud_api
   WHATSAPP_TOKEN=...
   WHATSAPP_PHONE_NUMBER_ID=...
   WHATSAPP_TEMPLATE_LANGUAGE=id
   ```
6. In AVOS **Settings → Reminders**, set "Send WhatsApp summary" to 1. Each user needs a WhatsApp number on their profile.

Meta charges per delivered utility template message (Indonesia rates on the Meta pricing page).
