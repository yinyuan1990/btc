import type { Metadata, Viewport } from "next";
import Script from "next/script";
import { ChunkReloadHandler } from "@/components/chunk-reload-handler";
import { Providers } from "@/components/providers";
import { SplashScreen } from "@/components/splash-screen";
import "./globals.css";

export const viewport: Viewport = {
  width: 'device-width',
  initialScale: 1,
  maximumScale: 1,
  userScalable: false,
};

export const metadata: Metadata = {
  title: "LongLinks",
  description: "安全、高效、便捷的C2C交易系统",
  icons: {
    icon: '/favicon.svg',
  },
};

const EARLY_CHUNK_GUARD = `
(function(){
  var KEY='_otc_cr',MAX=3,CD=25000;
  function go(){
    var n=+(sessionStorage.getItem(KEY)||0);
    var t=+(sessionStorage.getItem(KEY+'_t')||0);
    if(n>=MAX&&Date.now()-t<CD)return;
    sessionStorage.setItem(KEY,''+(n+1));
    sessionStorage.setItem(KEY+'_t',''+Date.now());
    var u=new URL(location.href);
    u.searchParams.set('_cr',Date.now().toString(36));
    location.replace(u.toString());
  }
  window.addEventListener('error',function(e){
    var m=(e.message||'')+(e.filename||'');
    if(m.indexOf('ChunkLoadError')>=0||m.indexOf('Loading chunk')>=0||m.indexOf('Failed to fetch dynamically imported')>=0){
      go();
    }
  },true);
  window.addEventListener('unhandledrejection',function(e){
    var r=e.reason;
    var m=r&&r.message?r.message:String(r||'');
    if(m.indexOf('ChunkLoadError')>=0||m.indexOf('Loading chunk')>=0){
      go();
    }
  });
})();
`;

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="zh-CN">
      <head>
        <Script id="chunk-guard" strategy="beforeInteractive">{EARLY_CHUNK_GUARD}</Script>
      </head>
      <body className="font-sans antialiased">
        <ChunkReloadHandler />
        <SplashScreen>
          <Providers>{children}</Providers>
        </SplashScreen>
      </body>
    </html>
  );
}
