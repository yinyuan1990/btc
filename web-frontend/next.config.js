/** @type {import('next').NextConfig} */
const nextConfig = {
  output: 'standalone',
  generateBuildId: async () => 'build-' + Date.now(),
  reactStrictMode: true,
  transpilePackages: [],
  swcMinify: true,
  // 跳过TypeScript和ESLint检查（生产环境编译）
  typescript: {
    ignoreBuildErrors: true,
  },
  eslint: {
    ignoreDuringBuilds: true,
  },
  // 解决 Windows 路径问题
  webpack: (config, { isServer }) => {
    config.resolve.fallback = { fs: false, path: false };
    
    // Socket.IO 客户端仅在浏览器端使用
    if (!isServer) {
      config.resolve.alias = {
        ...config.resolve.alias,
        'socket.io-client': require.resolve('socket.io-client/dist/socket.io.js'),
      };
    }
    
    return config;
  },
  async headers() {
    return [
      {
        source: '/:path*',
        headers: [
          {
            key: 'Access-Control-Allow-Origin',
            value: '*',
          },
        ],
      },
      {
        // 防止旧 HTML 引用已经不存在的旧 chunk 哈希
        source: '/((?!_next/static).*)',
        headers: [
          { key: 'Cache-Control', value: 'no-store, no-cache, must-revalidate' },
          { key: 'Pragma', value: 'no-cache' },
          { key: 'Expires', value: '0' },
        ],
      },
    ];
  },
  async rewrites() {
    // Docker 内使用 otc-nginx 容器名；本地开发使用 localhost:8000
    const apiTarget = process.env.API_INTERNAL_URL || 'http://localhost:8000';
    return [
      {
        source: '/api/:path*',
        destination: `${apiTarget}/api/:path*`,
      },
    ];
  },
};

module.exports = nextConfig;
