"use client";

import { use } from "react";
import { PostComposer } from "@/components/social/posts/post-composer";

export default function EditSocialPostPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params);
  return <PostComposer postId={Number(id)} />;
}
