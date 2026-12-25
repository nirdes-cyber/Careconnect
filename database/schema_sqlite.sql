-- CareConnect SQLite Schema (used for automated local testing)
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  first_name TEXT NOT NULL,
  last_name TEXT NOT NULL,
  username TEXT NOT NULL UNIQUE,
  email TEXT NOT NULL UNIQUE,
  phone TEXT DEFAULT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('user','psychologist','org_admin','admin','super_admin')),
  organization_id INTEGER DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','pending','suspended','inactive')),
  verification_status TEXT NOT NULL DEFAULT 'unverified' CHECK (verification_status IN ('unverified','pending','verified','rejected')),
  id_type TEXT DEFAULT NULL,
  id_number TEXT DEFAULT NULL UNIQUE,
  id_document_path TEXT DEFAULT NULL,
  verified_at TEXT DEFAULT NULL,
  verified_by INTEGER DEFAULT NULL,
  verification_note TEXT DEFAULT NULL,
  avatar_path TEXT DEFAULT NULL,
  bio TEXT DEFAULT NULL,
  date_of_birth TEXT DEFAULT NULL,
  gender TEXT DEFAULT NULL,
  address TEXT DEFAULT NULL,
  emergency_contact TEXT DEFAULT NULL,
  wellness_score INTEGER NOT NULL DEFAULT 75,
  license_number TEXT DEFAULT NULL UNIQUE,
  specialization TEXT DEFAULT NULL,
  qualification TEXT DEFAULT NULL,
  experience_years INTEGER DEFAULT NULL,
  consultation_fee REAL DEFAULT 0.00,
  availability TEXT DEFAULT NULL,
  rating REAL DEFAULT 0.00,
  notify_replies INTEGER NOT NULL DEFAULT 1,
  notify_appointments INTEGER NOT NULL DEFAULT 1,
  notify_system INTEGER NOT NULL DEFAULT 1,
  default_anonymous INTEGER NOT NULL DEFAULT 1,
  totp_secret_enc TEXT DEFAULT NULL,
  totp_enabled INTEGER NOT NULL DEFAULT 0,
  totp_recovery_hashes TEXT DEFAULT NULL,
  totp_enabled_at TEXT DEFAULT NULL,
  google_id TEXT DEFAULT NULL UNIQUE,
  auth_provider TEXT NOT NULL DEFAULT 'local',
  last_login_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS posts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  anon_post_code TEXT NOT NULL UNIQUE,
  user_id INTEGER NOT NULL,
  title TEXT NOT NULL,
  category TEXT NOT NULL CHECK (category IN ('Anxiety','Depression','Stress','Sleep Issues','Relationships','Academic Pressure','Other')),
  content TEXT NOT NULL,
  is_anonymous INTEGER NOT NULL DEFAULT 1,
  status TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new','pending','replied','flagged','hidden')),
  views_count INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS replies (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  post_id INTEGER NOT NULL,
  psychologist_id INTEGER NOT NULL,
  content TEXT NOT NULL,
  is_helpful INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'published' CHECK (status IN ('published','flagged','hidden')),
  is_read_by_user INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  FOREIGN KEY (psychologist_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS appointments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  booking_code TEXT NOT NULL UNIQUE,
  user_id INTEGER NOT NULL,
  psychologist_id INTEGER NOT NULL,
  appointment_date TEXT NOT NULL,
  appointment_time TEXT NOT NULL,
  session_type TEXT NOT NULL DEFAULT 'Video Consultation' CHECK (session_type IN ('Video Consultation','Audio Consultation','Chat Counseling','In-Person')),
  duration_minutes INTEGER NOT NULL DEFAULT 45,
  is_anonymous INTEGER NOT NULL DEFAULT 1,
  reason TEXT DEFAULT NULL,
  meeting_link TEXT DEFAULT NULL,
  psychologist_notes TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','confirmed','completed','cancelled','rescheduled')),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (psychologist_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  type TEXT NOT NULL DEFAULT 'system' CHECK (type IN ('reply','appointment','verification','system','report','mood')),
  title TEXT NOT NULL,
  message TEXT NOT NULL,
  link TEXT DEFAULT NULL,
  is_read INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS reports (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  reporter_id INTEGER NOT NULL,
  target_type TEXT NOT NULL CHECK (target_type IN ('post','reply','user')),
  target_id INTEGER NOT NULL,
  reason TEXT NOT NULL,
  details TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','reviewed','resolved','dismissed')),
  admin_note TEXT DEFAULT NULL,
  resolved_by INTEGER DEFAULT NULL,
  resolved_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS mood_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  mood TEXT NOT NULL CHECK (mood IN ('Great','Good','Okay','Stressed','Low','Anxious')),
  score INTEGER NOT NULL,
  note TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS contact_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  subject TEXT NOT NULL,
  message TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'unread' CHECK (status IN ('unread','read','replied')),
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT DEFAULT NULL,
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  actor_id INTEGER DEFAULT NULL,
  action TEXT NOT NULL,
  entity_type TEXT DEFAULT NULL,
  entity_id INTEGER DEFAULT NULL,
  details TEXT DEFAULT NULL,
  ip_address TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS password_resets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,
  expires_at TEXT NOT NULL,
  used_at TEXT DEFAULT NULL,
  requested_ip TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS session_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  appointment_id INTEGER NOT NULL,
  sender_role TEXT NOT NULL CHECK (sender_role IN ('user','psychologist')),
  sender_id INTEGER NOT NULL,
  message TEXT NOT NULL,
  is_read INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS patient_reports (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  report_code TEXT NOT NULL UNIQUE,
  appointment_id INTEGER DEFAULT NULL,
  patient_id INTEGER NOT NULL,
  doctor_id INTEGER DEFAULT NULL,
  title TEXT NOT NULL,
  severity_level TEXT NOT NULL DEFAULT 'Low' CHECK (severity_level IN ('Low','Moderate','High')),
  symptoms_notes TEXT DEFAULT NULL,
  diagnosis_summary TEXT NOT NULL,
  recommendations TEXT DEFAULT NULL,
  follow_up_plan TEXT DEFAULT NULL,
  mood_snapshot TEXT DEFAULT NULL,
  auto_generated INTEGER NOT NULL DEFAULT 0,
  source_type TEXT NOT NULL DEFAULT 'doctor_report' CHECK (source_type IN ('doctor_report','patient_note')),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS report_shares (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  report_id INTEGER NOT NULL,
  shared_by_patient_id INTEGER NOT NULL,
  target_doctor_id INTEGER NOT NULL,
  is_anonymous INTEGER NOT NULL DEFAULT 1,
  consent_note TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','revoked')),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (report_id, target_doctor_id),
  FOREIGN KEY (report_id) REFERENCES patient_reports(id) ON DELETE CASCADE,
  FOREIGN KEY (shared_by_patient_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (target_doctor_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS payment_transactions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  tx_code TEXT NOT NULL UNIQUE,
  user_id INTEGER NOT NULL,
  appointment_id INTEGER DEFAULT NULL,
  psychologist_id INTEGER DEFAULT NULL,
  amount REAL NOT NULL DEFAULT 0.00,
  currency TEXT NOT NULL DEFAULT 'NPR',
  gateway TEXT NOT NULL DEFAULT 'pending_setup' CHECK (gateway IN ('pending_setup','esewa','khalti','stripe','manual')),
  gateway_ref TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','paid','failed','refunded')),
  paid_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  FOREIGN KEY (psychologist_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS message_violations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  appointment_id INTEGER DEFAULT NULL,
  sender_role TEXT NOT NULL CHECK (sender_role IN ('user','psychologist')),
  sender_id INTEGER NOT NULL,
  violation_types TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS organizations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  org_code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  org_type TEXT NOT NULL DEFAULT 'hospital' CHECK (org_type IN ('hospital','clinic','school','government','ngo','other')),
  location TEXT DEFAULT NULL,
  contact_email TEXT DEFAULT NULL,
  contact_phone TEXT DEFAULT NULL,
  tagline TEXT DEFAULT NULL,
  description TEXT DEFAULT NULL,
  services TEXT DEFAULT NULL,
  operating_hours TEXT DEFAULT NULL,
  website TEXT DEFAULT NULL,
  emergency_phone TEXT DEFAULT NULL,
  is_public INTEGER NOT NULL DEFAULT 1,
  logo_path TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','pending','suspended')),
  created_by INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS org_inquiries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  inquiry_code TEXT NOT NULL UNIQUE,
  organization_id INTEGER NOT NULL,
  user_id INTEGER DEFAULT NULL,
  sender_name TEXT NOT NULL,
  sender_email TEXT DEFAULT NULL,
  subject TEXT NOT NULL,
  message TEXT NOT NULL,
  is_anonymous INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new','in_progress','resolved')),
  staff_reply TEXT DEFAULT NULL,
  replied_by INTEGER DEFAULT NULL,
  replied_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (replied_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS org_announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  organization_id INTEGER NOT NULL,
  title TEXT NOT NULL,
  category TEXT NOT NULL DEFAULT 'Notice' CHECK (category IN ('Notice','Wellness Camp','Workshop','Schedule Update','Helpline')),
  body TEXT NOT NULL,
  event_date TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'published' CHECK (status IN ('published','archived')),
  created_by INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS doctor_ratings (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  appointment_id INTEGER NOT NULL UNIQUE,
  user_id INTEGER NOT NULL,
  psychologist_id INTEGER NOT NULL,
  rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (psychologist_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS clinical_flags (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id INTEGER NOT NULL,
  doctor_id INTEGER NOT NULL,
  organization_id INTEGER DEFAULT NULL,
  appointment_id INTEGER DEFAULT NULL,
  post_id INTEGER DEFAULT NULL,
  flag_level TEXT NOT NULL DEFAULT 'watch' CHECK (flag_level IN ('watch','high','critical')),
  flag_label TEXT NOT NULL DEFAULT 'Needs Follow-Up',
  note TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','resolved')),
  resolved_by INTEGER DEFAULT NULL,
  resolved_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL,
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE SET NULL,
  FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS user_sessions (
  id TEXT PRIMARY KEY,
  data TEXT NOT NULL,
  expires_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
