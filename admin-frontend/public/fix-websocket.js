// 强制修复 WebSocket 配置
(function() {
  console.log('🔧 强制修复 WebSocket 配置...');
  
  // 拦截 Echo 的创建
  const originalFetch = window.fetch;
  window.fetch = function(...args) {
    let url = args[0];
    
    // 拦截 broadcasting/auth 请求，改为 admin/broadcasting/auth
    if (typeof url === 'string' && url.includes('/broadcasting/auth') && !url.includes('/admin/broadcasting/auth')) {
      console.log('🔧 拦截请求:', url);
      url = url.replace('/broadcasting/auth', '/admin/broadcasting/auth');
      args[0] = url;
      console.log('🔧 修改为:', url);
    }
    
    return originalFetch.apply(this, args);
  };
  
  console.log('✅ WebSocket 配置已修复');
})();
