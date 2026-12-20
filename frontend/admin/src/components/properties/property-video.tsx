import { useTranslations } from "next-intl";
import { PlayCircle } from "lucide-react";
import { Card } from "@/components/ui/card";

/** The embeddable player URL for a YouTube / Instagram / TikTok / Facebook link, or null. */
export function videoEmbedUrl(url: string): { src: string; vertical: boolean } | null {
  try {
    const link = new URL(url);
    const host = link.hostname.replace(/^(www|m)\./, "");
    if (host === "youtu.be") return { src: `https://www.youtube-nocookie.com/embed/${link.pathname.slice(1)}`, vertical: false };
    if (host === "youtube.com") {
      const shorts = link.pathname.match(/^\/shorts\/([\w-]+)/);
      if (shorts) return { src: `https://www.youtube-nocookie.com/embed/${shorts[1]}`, vertical: true };
      const id = link.searchParams.get("v");
      if (id) return { src: `https://www.youtube-nocookie.com/embed/${id}`, vertical: false };
    }
    if (host === "instagram.com") {
      const post = link.pathname.match(/^\/(reel|p|tv)\/([\w-]+)/);
      if (post) return { src: `https://www.instagram.com/${post[1]}/${post[2]}/embed`, vertical: true };
    }
    if (host === "tiktok.com") {
      const video = link.pathname.match(/\/video\/(\d+)/);
      if (video) return { src: `https://www.tiktok.com/embed/v2/${video[1]}`, vertical: true };
    }
    if (host === "facebook.com" || host === "fb.watch") {
      return { src: `https://www.facebook.com/plugins/video.php?href=${encodeURIComponent(url)}&show_text=false`, vertical: link.pathname.includes("/reel") };
    }
  } catch {
    // not a URL
  }
  return null;
}

export function PropertyVideo({ url, title }: { url: string; title: string }) {
  const t = useTranslations("PropertyExtras");
  const embed = videoEmbedUrl(url);
  return (
    <Card radius="md">
      <p className="mb-3 text-[0.7rem] font-bold tracking-wide text-text-muted uppercase">{t("video")}</p>
      {embed ? (
        <div className={`mx-auto overflow-hidden rounded-xl bg-black ${embed.vertical ? "aspect-[9/16] max-w-sm" : "aspect-video"}`}>
          <iframe
            src={embed.src}
            title={`${t("video")} · ${title}`}
            loading="lazy"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
            allowFullScreen
            className="h-full w-full border-0"
          />
        </div>
      ) : (
        <a href={url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-2 font-semibold text-gold-primary hover:underline">
          <PlayCircle size={20} aria-hidden="true" />
          {t("watchVideo")}
        </a>
      )}
    </Card>
  );
}
