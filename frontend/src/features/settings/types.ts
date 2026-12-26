export type SystemAbout = {
  backend: string;
  laravel: string;
  php: string;
  database: { engine: string; version: string };
  environment: string;
  debug: boolean;
  timezone: string;
  unlocked_until: string | null;
};

export type ConfidentialInfo = {
  database: { host: string; port: string; name: string; username: string };
  paths: Record<string, string>;
  unlocked_until: string;
};

export type LoginLogStatus = "success" | "failed";

export type LoginLog = {
  id: number;
  user: { id: number; name: string } | null;
  email: string;
  status: LoginLogStatus;
  ip_address: string | null;
  user_agent: string | null;
  logged_in_at: string;
  last_activity_at: string | null;
  logged_out_at: string | null;
  duration_seconds: number | null;
};
