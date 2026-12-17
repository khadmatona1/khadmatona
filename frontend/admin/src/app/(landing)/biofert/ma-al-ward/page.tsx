import { permanentRedirect } from "next/navigation";

// The rose water page moved to the ZADIBIO brand; keep old links working.
export default function OldRoseWaterRoute() {
  permanentRedirect("/zadibio/ma-al-ward");
}
