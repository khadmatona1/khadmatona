export type PostType = "image" | "carousel" | "reel" | "story";
export type PostStatus = "draft" | "scheduled" | "publishing" | "published" | "failed";
export type PostAction = "draft" | "schedule" | "publish_now";
export type PostCrop = "4:5" | "1:1";

export interface PostMedia {
  kind: "image" | "video";
  source: "cloudinary" | "local";
  ref: string;
  preview_url?: string;
}

export interface SocialPost {
  id: number;
  type: PostType;
  caption: string | null;
  crop: PostCrop;
  status: PostStatus;
  scheduled_at: string | null;
  published_at: string | null;
  permalink: string | null;
  error_code: string | null;
  error_message: string | null;
  media: PostMedia[];
  created_by: { id: number; name: string | null } | null;
  created_at: string | null;
}

export interface SocialPostList {
  posts: SocialPost[];
  counts: Record<"scheduled" | "published" | "draft" | "failed", number>;
  account: { connected: boolean; usable: boolean; name: string | null };
}

export interface SocialPostValues {
  type: PostType;
  caption: string;
  crop: PostCrop;
  media: PostMedia[];
  action: PostAction;
  scheduled_at: string | null;
}

export type UploadTicket =
  | { mode: "server" }
  | { mode: "cloudinary"; upload_url: string; api_key: string; folder: string; timestamp: string; signature: string };
