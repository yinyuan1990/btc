import { useState, useEffect } from 'react';
import { Outlet, useNavigate, useLocation } from 'react-router-dom';
import { Layout, Menu, Avatar, Dropdown, message } from 'antd';
import {
  LayoutDashboard,
  Users,
  FileText,
  Settings,
  History,
  Shield,
  BarChart3,
  User,
  LogOut,
  Wallet,
  MessageCircle,
  UserPlus,
} from 'lucide-react';
import type { MenuProps } from 'antd';

const { Header, Sider, Content } = Layout;

export default function AdminLayout() {
  const navigate = useNavigate();
  const location = useLocation();
  const [collapsed, setCollapsed] = useState(false);
  const [username, setUsername] = useState('管理员');
  const [role, setRole] = useState<string>('admin');

  useEffect(() => {
    const token = localStorage.getItem('admin_token');
    if (!token) {
      message.warning('请先登录');
      navigate('/login', { replace: true });
      return;
    }

    const userStr = localStorage.getItem('admin_user');
    if (userStr) {
      try {
        const user = JSON.parse(userStr);
        setUsername(user.username || '管理员');
        setRole(user.role || 'admin');
      } catch (e) {
        console.error('解析用户信息失败:', e);
      }
    }
  }, [navigate]);

  const isSuperAdmin = role === 'super_admin' || role === 'admin';

  const allMenuItems: MenuProps['items'] = [
    {
      key: '/dashboard',
      icon: <LayoutDashboard size={18} />,
      label: '仪表盘',
    },
    {
      key: 'user-management',
      icon: <Users size={18} />,
      label: '用户管理',
      children: [
        {
          key: '/user',
          label: '用户列表',
        },
        {
          key: '/kyc/pending',
          label: 'KYC审核',
        },
        {
          key: '/merchant',
          label: '承兑商管理',
        },
      ],
    },
    {
      key: 'order-management',
      icon: <FileText size={18} />,
      label: '订单管理',
      children: [
        {
          key: '/order',
          label: '订单列表',
        },
        {
          key: '/order/listing',
          label: '挂单管理',
        },
        {
          key: '/order/transfer-failures',
          label: '异常转账',
        },
        {
          key: '/proof/review',
          label: '凭证审核',
        },
        {
          key: '/arbitration',
          label: '仲裁管理',
        },
      ],
    },
    {
      key: 'finance-management',
      icon: <BarChart3 size={18} />,
      label: '财务管理',
      children: [
        {
          key: '/finance/profit',
          label: '利润报表',
        },
        {
          key: '/finance/fund-flow',
          label: '买卖U明细',
        },
        {
          key: '/finance/ga-commission',
          label: '总代理佣金',
        },
      ],
    },
    {
      key: '/withdraw',
      icon: <FileText size={18} />,
      label: '提现管理',
    },
    {
      key: 'deposit-audit',
      icon: <Wallet size={18} />,
      label: '保证金审核',
      children: [
        { key: '/deposit-audit/deposits', label: '充值审核' },
        { key: '/deposit-audit/withdrawals', label: '提现审核' },
      ],
    },
    {
      key: '/crypto-withdraw/list',
      icon: <Wallet size={18} />,
      label: 'USDT提币审核',
    },
    {
      key: 'system-config',
      icon: <Settings size={18} />,
      label: '系统配置',
      children: [
        {
          key: '/config/deposit',
          label: '保证金配置',
        },
        {
          key: '/config/rate',
          label: '汇率配置',
        },
        {
          key: '/config/order',
          label: '订单配置',
        },
        {
          key: '/config/profit',
          label: '分润配置',
        },
        {
          key: '/config/profit-share',
          label: '利润分配',
        },
        {
          key: '/config/customer-service',
          label: '客服配置',
        },
        {
          key: '/config/email-test',
          label: '邮箱测试',
        },
        {
          key: '/config/sms',
          label: '短信&通知配置',
        },
        {
          key: '/config/history',
          label: '配置历史',
        },
        {
          key: '/config/guide-file',
          label: '新手指南',
        },
        {
          key: '/config/guide',
          label: '配置说明',
        },
      ],
    },
    {
      key: '/payment-account',
      icon: <FileText size={18} />,
      label: '收款账户',
    },
    {
      key: 'contract-management',
      icon: <Shield size={18} />,
      label: 'Usdt-tron管理',
      children: [
        {
          key: '/contract/transactions',
          label: '交易记录',
        },
        {
          key: '/contract/asset-audit',
          label: '资金验证',
        },
        {
          key: '/contract/trx-guide',
          label: 'TRX说明',
        },
        {
          key: '/contract/wallet',
          label: '地址/私钥管理',
        },
        {
          key: '/contract/security',
          label: '安全设置',
        },
      ],
    },
    {
      key: 'stats',
      icon: <BarChart3 size={18} />,
      label: '数据统计',
      children: [
        {
          key: '/stats/trade',
          label: '交易统计',
        },
      ],
    },
    {
      key: '/log',
      icon: <History size={18} />,
      label: '操作日志',
    },
    {
      key: 'customer-service',
      icon: <MessageCircle size={18} />,
      label: '客服中心',
      children: [
        {
          key: '/customer-service',
          label: '客服消息',
        },
        {
          key: '/customer-service/tickets',
          label: '工单管理',
        },
      ],
    },
    {
      key: 'bmember-management',
      icon: <Users size={18} />,
      label: 'B端会员管理',
      children: [
        {
          key: '/bmember/accounts',
          label: '会员账户',
        },
        {
          key: '/bmember/deposits',
          label: 'CNY充值审核',
        },
        {
          key: '/bmember/withdrawals',
          label: 'CNY提现审核',
        },
      ],
    },
    {
      key: 'agent-management',
      icon: <Users size={18} />,
      label: '代理商管理',
      children: [
        {
          key: '/agent/list',
          label: '代理列表',
        },
        {
          key: '/agent/commission-config',
          label: '佣金配置',
        },
        {
          key: '/agent/withdrawal-review',
          label: '提现审核',
        },
      ],
    },
    {
      key: 'forex-management',
      icon: <Wallet size={18} />,
      label: '外汇平台管理',
      children: [
        {
          key: '/forex-platform/list',
          label: '平台列表',
        },
        {
          key: '/forex-platform/reconciliation',
          label: '对账管理',
        },
        {
          key: '/forex-platform/withdraw-audit',
          label: '提现审核',
        },
      ],
    },
  ];

  const superAdminOnlyKeys = ['system-config', 'contract-management', '/sub-admin'];

  const filteredMenuItems = isSuperAdmin
    ? [
        ...allMenuItems,
        {
          key: '/sub-admin',
          icon: <UserPlus size={18} />,
          label: '子账号管理',
        },
      ]
    : allMenuItems.filter((item: any) => !superAdminOnlyKeys.includes(item.key));

  const handleMenuClick = ({ key }: { key: string }) => {
    navigate(key);
  };

  const handleLogout = () => {
    localStorage.removeItem('admin_token');
    localStorage.removeItem('admin_user');
    message.success('已退出登录');
    navigate('/login');
  };

  const userMenuItems: MenuProps['items'] = [
    {
      key: 'logout',
      icon: <LogOut size={16} />,
      label: '退出登录',
      onClick: handleLogout,
    },
  ];

  const getSelectedKey = () => {
    const path = location.pathname;
    if (path.startsWith('/user')) return '/user';
    if (path.startsWith('/kyc')) return '/kyc/pending';
    if (path.startsWith('/merchant')) return '/merchant';
    if (path.startsWith('/order/listing')) return '/order/listing';
    if (path.startsWith('/order')) return '/order';
    if (path.startsWith('/proof')) return '/proof/review';
    if (path.startsWith('/arbitration')) return '/arbitration';
    if (path.startsWith('/withdraw')) return '/withdraw';
    if (path.startsWith('/deposit-audit/deposits')) return '/deposit-audit/deposits';
    if (path.startsWith('/deposit-audit/withdrawals')) return '/deposit-audit/withdrawals';
    if (path.startsWith('/config/deposit')) return '/config/deposit';
    if (path.startsWith('/config/rate')) return '/config/rate';
    if (path.startsWith('/config/order')) return '/config/order';
    if (path.startsWith('/config/fee')) return '/config/fee';
    if (path.startsWith('/config/customer-service')) return '/config/customer-service';
    if (path.startsWith('/config/profit')) return '/config/profit';
    if (path.startsWith('/config/history')) return '/config/history';
    if (path.startsWith('/finance/ga-commission')) return '/finance/ga-commission';
    if (path.startsWith('/finance/fund-flow')) return '/finance/fund-flow';
    if (path.startsWith('/finance/profit')) return '/finance/profit';
    if (path.startsWith('/payment-account')) return '/payment-account';
    if (path.startsWith('/contract/overview')) return '/contract/overview';
    if (path.startsWith('/contract/transactions')) return '/contract/transactions';
    if (path.startsWith('/contract/asset-audit')) return '/contract/asset-audit';
    if (path.startsWith('/contract/wallet')) return '/contract/wallet';
    if (path.startsWith('/contract/security')) return '/contract/security';
    if (path.startsWith('/stats/trade')) return '/stats/trade';
    if (path.startsWith('/log')) return '/log';
    if (path === '/customer-service') return '/customer-service';
    if (path.startsWith('/customer-service/tickets')) return '/customer-service/tickets';
    if (path.startsWith('/bmember/accounts')) return '/bmember/accounts';
    if (path.startsWith('/bmember/deposits')) return '/bmember/deposits';
    if (path.startsWith('/bmember/withdrawals')) return '/bmember/withdrawals';
    if (path.startsWith('/agent/list')) return '/agent/list';
    if (path.startsWith('/agent/commission-config')) return '/agent/commission-config';
    if (path.startsWith('/agent/withdrawal-review')) return '/agent/withdrawal-review';
    if (path.startsWith('/bmerchant/list')) return '/bmerchant/list';
    if (path.startsWith('/forex-platform')) return '/forex-platform/list';
    if (path.startsWith('/sub-admin')) return '/sub-admin';
    return path;
  };

  return (
    <Layout style={{ height: '100vh', overflow: 'hidden' }}>
      <Sider
        collapsible
        collapsed={collapsed}
        onCollapse={setCollapsed}
        theme="light"
        style={{
          borderRight: '1px solid #f0f0f0',
          height: '100vh',
          position: 'fixed',
          left: 0,
          top: 0,
          bottom: 0,
          zIndex: 100,
          overflow: 'hidden',
        }}
      >
        <div style={{ display: 'flex', flexDirection: 'column', height: '100%' }}>
          <div
            style={{
              height: 64,
              flexShrink: 0,
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              borderBottom: '1px solid #f0f0f0',
              fontSize: collapsed ? 16 : 20,
              fontWeight: 'bold',
              color: '#1890ff',
            }}
          >
            {collapsed ? '管理' : 'USDT托管管理'}
          </div>
          <div style={{ flex: 1, overflowY: 'auto', overflowX: 'hidden' }}>
            <Menu
              theme="light"
              mode="inline"
              selectedKeys={[getSelectedKey()]}
              items={filteredMenuItems}
              onClick={handleMenuClick}
              style={{
                borderRight: 0,
              }}
            />
          </div>
        </div>
      </Sider>
      <Layout style={{ marginLeft: collapsed ? 80 : 200, transition: 'margin-left 0.2s' }}>
        <Header
          style={{
            padding: '0 24px',
            background: '#fff',
            display: 'flex',
            justifyContent: 'flex-end',
            alignItems: 'center',
            borderBottom: '1px solid #f0f0f0',
            position: 'sticky',
            top: 0,
            zIndex: 50,
          }}
        >
          <Dropdown menu={{ items: userMenuItems }} placement="bottomRight">
            <div style={{ cursor: 'pointer', display: 'flex', alignItems: 'center', gap: 8 }}>
              <Avatar icon={<User size={16} />} />
              <span>{username}</span>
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
