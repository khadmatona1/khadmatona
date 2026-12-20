export interface User {
  id: number;
  name: string;
  email: string;
  locale: string | null;
  theme_preference: string | null;
  is_active: boolean;
  contact_id: number | null;
  /** Authenticator-app second factor turned on for this account. */
  two_factor_enabled?: boolean;
  roles?: string[];
  /** Admin, or a collaborator granted 'manage-social-posts' from the Users screen. */
  can_publish_social?: boolean;
  email_verified_at: string | null;
  created_at: string;
}
