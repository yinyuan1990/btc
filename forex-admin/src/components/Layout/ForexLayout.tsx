import { useState, useEffect } from 'react';
import { Outlet, useNavigate, useLocation } from 'react-router-dom';
import { Layout, Menu, Avatar, Dropdown, message } from 'antd';
import { LayoutDashboard, FileText, Wallet, Lock, User, LogOut, ArrowLeftRight, Key, ArrowDownToLine } from 'lucide-react';
import type { MenuProps } from 'antd';

const { Header, Sider, Content } = Layout;

export default function ForexLayout() {
  const navigate = useNavigate();
  const location = useLocation();
  const [collapsed, setCollapsed] = useState(false);
  const [platformName, setPlatformName] = useState('外汇平台');

  useEffect(() => {
    const token = localStorage.getItem('forex_token');
    if (!token) { navigate('/login', { replace: true }); return; }
    const p = localStorage.getItem('forex_platform');
    if (p) {
      try { setPlatformName(JSON.parse(p).name || '外汇平台'); } catch {}
    }
  }, [navigate]);

  const menuItems: MenuProps['items'] = [
    { key: '/dashboard', icon: <LayoutDashboard size={18} />, label: '仪表盘' },
    { key: '/orders', icon: <FileText size={18} />, label: '订单管理' },
    { key: '/fund-flow', icon: <ArrowLeftRight size={18} />, label: '资金流水' },
    { key: '/wallet', icon: <Wallet size={18} />, label: '收款地址' },
    { key: '/withdraw', icon: <ArrowDownToLine size={18} />, label: '提现' },
    { key: '/api-credentials', icon: <Key size={18} />, label: 'API 密钥' },
    { key: '/change-password', icon: <Lock size={18} />, label: '修改密码' },
  ];

  const handleLogout = () => {
    localStorage.removeItem('forex_token');
    localStorage.removeItem('forex_platform');
    message.success('已退出');
    navigate('/login');
  };

  const userMenuItems: MenuProps['items'] = [
    { key: 'logout', icon: <LogOut size={16} />, label: '退出登录', onClick: handleLogout },
  ];

  return (
    <Layout style={{ height: '100vh', overflow: 'hidden' }}>
      <Sider collapsible collapsed={collapsed} onCollapse={setCollapsed} theme="light"
        style={{ borderRight: '1px solid #f0f0f0', height: '100vh', position: 'fixed', left: 0, top: 0, bottom: 0, zIndex: 100 }}>
        <div style={{ display: 'flex', flexDirection: 'column', height: '100%' }}>
          <div style={{ height: 64, flexShrink: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', borderBottom: '1px solid #f0f0f0', fontSize: collapsed ? 14 : 18, fontWeight: 'bold', color: '#1890ff' }}>
            {collapsed ? '外汇' : '外汇平台管理'}
          </div>
          <div style={{ flex: 1, overflowY: 'auto' }}>
            <Menu theme="light" mode="inline" selectedKeys={[location.pathname]} items={menuItems} onClick={({ key }) => navigate(key)} style={{ borderRight: 0 }} />
          </div>
        </div>
      </Sider>
      <Layout style={{ marginLeft: collapsed ? 80 : 200, transition: 'margin-left 0.2s' }}>
        <Header style={{ padding: '0 24px', background: '#fff', display: 'flex', justifyContent: 'flex-end', alignItems: 'center', borderBottom: '1px solid #f0f0f0', position: 'sticky', top: 0, zIndex: 50 }}>
          <Dropdown menu={{ items: userMenuItems }} placement="bottomRight">
            <div style={{ cursor: 'pointer', display: 'flex', alignItems: 'center', gap: 8 }}>
              <Avatar icon={<User size={16} />} />
              <span>{platformName}</span>
            </div>
          </Dropdown>
        </Header>
        <Content style={{ margin: '24px 16px', padding: 24, background: '#f5f5f5', minHeight: 280, overflowY: 'auto', height: 'calc(100vh - 64px)' }}>
          <div style={{ background: '#fff', padding: 24, borderRadius: 8 }}>
            <Outlet />
          </div>
        </Content>
      </Layout>
    </Layout>
  );
}
