import { api } from "@/lib/api";
import type { PostMedia, SocialPost, SocialPostList, SocialPostValues, UploadTicket } from "@/types/social-posts";

const BASE = "/api/v1/social/posts";

export function listSocialPosts(params: { from: string; to: string; status?: string }): Promise<SocialPostList> {
  const search = new URLSearchParams({ from: params.from, to: params.to });
  if (params.status) search.set("status", params.status);
  return api.get<SocialPostList>(`${BASE}?${search.toString()}`);
}

export const getSocialPost = (id: number | string) => api.get<SocialPost>(`${BASE}/${id}`);
export const createSocialPost = (values: SocialPostValues) => api.post<SocialPost>(BASE, values);
export const updateSocialPost = (id: number, values: SocialPostValues) => api.put<SocialPost>(`${BASE}/${id}`, values);
export const deleteSocialPost = (id: number) => api.delete<void>(`${BASE}/${id}`);
export const retrySocialPost = (id: number) => api.post<SocialPost>(`${BASE}/${id}/retry`);

function uploadWithProgress(url: string, form: FormData, onProgress: (ratio: number) => void): Promise<Record<string, unknown>> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", url);
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) onProgress(event.loaded / event.total);
    };
    xhr.onload = () => {
      try {
        const body = JSON.parse(xhr.responseText) as Record<string, unknown>;
        if (xhr.status >= 200 && xhr.status < 300) resolve(body);
        else reject(new Error(((body.error as { message?: string } | undefined)?.message) ?? "Téléversement refusé."));
      } catch {
        reject(new Error("Téléversement refusé."));
      }
    };
    xhr.onerror = () => reject(new Error("Connexion perdue pendant le téléversement."));
    xhr.send(form);
  });
}

/**
 * Uploads one photo or video. In production it goes straight to Cloudinary
 * with a ticket signed by the API (videos are too large to pass through it);
 * the post only keeps the returned public_id.
 */
export async function uploadPostMedia(file: File, onProgress: (ratio: number) => void): Promise<PostMedia> {
  const ticket = await api.post<UploadTicket>(`${BASE}/upload-ticket`);

  if (ticket.mode === "server") {
    const form = new FormData();
    form.append("file", file);
    const media = await api.postForm<PostMedia>(`${BASE}/upload`, form);
    onProgress(1);
    return media;
  }

  const form = new FormData();
  form.append("file", file);
  form.append("api_key", ticket.api_key);
  form.append("timestamp", ticket.timestamp);
  form.append("folder", ticket.folder);
  form.append("signature", ticket.signature);
  const result = await uploadWithProgress(ticket.upload_url, form, onProgress);
  const kind = result.resource_type === "video" ? "video" : "image";
  const publicId = String(result.public_id ?? "");
  const previewUrl = kind === "video"
    ? String(result.secure_url ?? "").replace("/video/upload/", "/video/upload/so_0,c_fill,ar_4:5,w_480/").replace(/\.[a-z0-9]+$/i, ".jpg")
    : String(result.secure_url ?? "").replace("/image/upload/", "/image/upload/c_fill,g_auto,ar_4:5,w_480/f_auto,q_auto/");
  return { kind, source: "cloudinary", ref: publicId, preview_url: previewUrl };
}
