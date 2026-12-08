-- =====================================================================================
--  ROWA Portal - migration: WhatsApp payment receipt message without the "Balance" line
--
--  For a database installed BEFORE this change. New installations do NOT need it
--  (02_seed_master.sql already has the template without the line).
--
--  1. Take a backup (Settings -> Database Backup, and download it).
--  2. Run:  mysql -u USER -p --default-character-set=utf8mb4 rowa_portal < database/08_receipt_message_without_balance.sql
--
--  What it changes: ONLY the text of the 'payment_receipt' WhatsApp template - the line
--  "Balance: ₹{BALANCE}" is removed. No payment, receipt, maintenance or ledger data is touched.
--
--  Not changed on purpose:
--   - A template linked to a Meta-approved Cloud API template (cloud_template_name set). Its
--     placeholders must match the copy approved by Meta, so remove {BALANCE} from the Meta template
--     first (WhatsApp Manager), get it approved, then remove the line in WhatsApp > Templates.
--   - A template whose wording was customised (the exact line is not found). Edit it in
--     WhatsApp > Templates instead. The final SELECT shows whether {BALANCE} is still present.
--   - The 'maintenance_reminder' template ({BALANCE} there is the amount the owner has to pay).
--
--  Safe to run more than once.
--
--  ROLLBACK: restore the template text in WhatsApp > Templates (add "Balance: ₹{BALANCE}" back
--  under "Payment Mode: {PAYMENT_MODE}"), or restore the backup.
-- =====================================================================================

SET NAMES utf8mb4;

UPDATE whatsapp_templates
SET message_body = REPLACE(REPLACE(message_body, 'Balance: ₹{BALANCE}\r\n', ''), 'Balance: ₹{BALANCE}\n', '')
WHERE template_key = 'payment_receipt'
  AND (cloud_template_name IS NULL OR cloud_template_name = '')
  AND message_body LIKE '%Balance: ₹{BALANCE}%';

SELECT template_key,
       cloud_template_name,
       message_body LIKE '%{BALANCE}%' AS still_has_balance
FROM whatsapp_templates
WHERE template_key = 'payment_receipt';
