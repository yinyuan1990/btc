import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Form, Button, message } from 'antd';
import { ArrowLeft } from 'lucide-react';
import { register } from '@/api/auth';
import './Login.css';

export default function Register() {
  const navigate = useNavigate();
  const [loading, setLoading] = useState(false);
  const [form] = Form.useForm();

  const onFinish = async (values: { username: string; password: string; password_confirmation: string }) => {
    if (values.password !== values.password_confirmation) {
      message.error('两次密码输入不一致');
      return;
    }

    setLoading(true);
    try {
      await register(values);
      message.success('注册成功，请登录');
      setTimeout(() => {
        navigate('/login');
      }, 1500);
    } catch (error: any) {
      message.error(error.message || '注册失败');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div style={{ minHeight: '100vh', width: '100vw', display: 'flex', margin: 0, padding: 0 }}>
      {/* 左侧注册区域 - 浅色黑 */}
      <div
        style={{
          flex: '0 0 480px',
          background: '#1a2332',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
          padding: '40px',
        }}
      >
        <div style={{ width: '100%', maxWidth: '380px' }}>
          {/* 返回按钮 */}
          <button
            onClick={() => navigate('/login')}
            style={{
              display: 'flex',
              alignItems: 'center',
              gap: '8px',
              background: 'transparent',
              border: 'none',
              color: '#8b95a8',
              cursor: 'pointer',
              marginBottom: '32px',
              fontSize: '14px',
            }}
          >
            <ArrowLeft size={18} />
            <span>返回登录</span>
          </button>

          {/* Logo */}
          <div style={{ textAlign: 'center', marginBottom: '48px' }}>
            <h1 style={{ fontSize: '32px', fontWeight: 'bold', color: '#5b6eef', marginBottom: '8px' }}>
              管理员注册
            </h1>
            <p style={{ color: '#8b95a8', fontSize: '14px' }}>申请成为系统管理员</p>
          </div>

          {/* 表单区域 */}
          <Form form={form} onFinish={onFinish} autoComplete="off">
            <Form.Item
              name="username"
              rules={[
                { required: true, message: '请输入用户名' },
                { min: 4, message: '用户名至少4位' },
                { max: 20, message: '用户名最多20位' },
              ]}
              style={{ marginBottom: '16px' }}
            >
              <input
                className="dark-input-force"
                placeholder="请输入用户名（4-20位）"
                maxLength={20}
              />
            </Form.Item>

            <Form.Item
              name="password"
              rules={[
                { required: true, message: '请输入密码' },
                { min: 8, message: '密码至少8位' },
                { max: 16, message: '密码最多16位' },
              ]}
              style={{ marginBottom: '16px' }}
            >
              <input
                className="dark-input-force"
                type="password"
                placeholder="请设置密码（8-16位）"
                maxLength={16}
              />
            </Form.Item>

            <Form.Item
              name="password_confirmation"
              rules={[{ required: true, message: '请再次输入密码' }]}
              style={{ marginBottom: '24px' }}
            >
              <input
                className="dark-input-force"
                type="password"
                placeholder="请再次输入密码"
                maxLength={16}
              />
            </Form.Item>

            <Button
              type="primary"
              htmlType="submit"
              block
              loading={loading}
              style={{
                height: '48px',
                fontSize: '16px',
                fontWeight: '500',
                background: '#5b6eef',
                border: 'none',
                borderRadius: '8px',
                outline: 'none',
                boxShadow: 'none',
              }}
              onMouseDown={(e) => e.currentTarget.style.outline = 'none'}
              onFocus={(e) => e.currentTarget.style.outline = 'none'}
            >
              {loading ? '提交中...' : '提交注册申请'}
            </Button>
          </Form>

          <div style={{ marginTop: '24px', textAlign: 'center' }}>
            <p style={{ color: '#6b7280', fontSize: '12px', lineHeight: '1.6' }}>
              注册后即可登录使用
            </p>
          </div>
        </div>
      </div>

      {/* 右侧装饰区域 - 深色黑 */}
      <div
        style={{
          flex: 1,
          background: '#0d1421',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
          padding: '40px',
        }}
      >
        <div style={{ textAlign: 'center', maxWidth: '500px' }}>
          <h2 style={{ fontSize: '36px', fontWeight: 'bold', color: '#5b6eef', marginBottom: '24px' }}>
            加入管理团队
          </h2>
          <p style={{ fontSize: '16px', color: '#8b95a8', lineHeight: '1.8' }}>
            成为USDT托管平台的管理员<br />
            协助管理用户、订单和系统配置<br />
            提交申请后请耐心等待审核
          </p>
        </div>
      </div>
    </div>
  );
}
