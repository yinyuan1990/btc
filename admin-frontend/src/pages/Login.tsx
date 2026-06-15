import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { Form, Input, Button, message, ConfigProvider } from 'antd';
import { login } from '@/api/auth';
import './Login.css';

export default function Login() {
  const navigate = useNavigate();
  const [loading, setLoading] = useState(false);
  const [loginType, setLoginType] = useState<'sms' | 'password'>('sms');
  const [countdown, setCountdown] = useState(0);
  const [passwordForm] = Form.useForm();
  const [smsForm] = Form.useForm();

  // 倒计时
  useEffect(() => {
    if (countdown > 0) {
      const timer = setTimeout(() => setCountdown(countdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [countdown]);

  const handleSendCode = async () => {
    const phone = smsForm.getFieldValue('phone');
    if (!phone || !/^1[3-9]\d{9}$/.test(phone)) {
      message.error('请输入正确的手机号');
      return;
    }
    try {
      // TODO: 调用发送验证码API
      message.success('验证码已发送');
      setCountdown(60);
    } catch (error: any) {
      message.error(error.message || '发送失败');
    }
  };

  const onPasswordFinish = async (values: { username: string; password: string }) => {
    setLoading(true);
    try {
      const response: any = await login({
        username: values.username?.trim(),
        password: values.password?.trim(),
      });
      
      const token = response?.data?.token;
      const admin = response?.data?.admin;
      
      if (!token) {
        message.error('登录失败：未获取到token');
        return;
      }
      
      localStorage.setItem('admin_token', token);
      if (admin) {
        localStorage.setItem('admin_user', JSON.stringify(admin));
      }
      
      message.success('登录成功');
      
      setTimeout(() => {
        navigate('/dashboard', { replace: true });
      }, 100);
    } catch (error: any) {
      const backendMessage = error?.response?.data?.message;
      message.error(backendMessage || error.message || '登录失败');
    } finally {
      setLoading(false);
    }
  };

  const onSmsFinish = async () => {
    setLoading(true);
    try {
      // TODO: 调用验证码登录API
      message.success('登录成功');
      setTimeout(() => {
        navigate('/dashboard', { replace: true });
      }, 100);
    } catch (error: any) {
      message.error(error.message || '登录失败');
    } finally {
      setLoading(false);
    }
  };

  return (
    <ConfigProvider
      theme={{
        token: {
          colorBgContainer: '#141b2d',
          colorBorder: '#2d3748',
          colorText: '#e5e7eb',
          colorTextPlaceholder: '#6b7280',
          colorPrimaryHover: '#4a5568',
        },
        components: {
          Input: {
            colorBgContainer: '#141b2d',
            colorBorder: '#2d3748',
            colorText: '#e5e7eb',
            colorTextPlaceholder: '#6b7280',
            activeBg: '#141b2d',
            hoverBg: '#141b2d',
          },
          Button: {
            defaultBg: '#141b2d',
            defaultBorderColor: '#2d3748',
            defaultColor: '#e5e7eb',
          },
        },
      }}
    >
      <div style={{ minHeight: '100vh', width: '100vw', display: 'flex', margin: 0, padding: 0 }}>
        {/* 左侧登录区域 - 浅色黑 */}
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
            {/* Logo */}
            <div style={{ textAlign: 'center', marginBottom: '48px' }}>
              <h1 style={{ fontSize: '32px', fontWeight: 'bold', color: '#5b6eef', marginBottom: '8px' }}>
                USDT托管
              </h1>
              <p style={{ color: '#8b95a8', fontSize: '14px' }}>管理后台</p>
            </div>

            {/* 选项卡 */}
            <div style={{ marginBottom: '24px' }}>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px', background: '#0d1421', padding: '4px', borderRadius: '8px' }}>
                <button
                  onClick={() => setLoginType('sms')}
                  style={{
                    padding: '10px',
                    background: loginType === 'sms' ? '#1a2332' : 'transparent',
                    color: loginType === 'sms' ? '#e5e7eb' : '#6b7280',
                    border: 'none',
                    borderRadius: '6px',
                    cursor: 'pointer',
                    fontSize: '14px',
                    fontWeight: '500',
                    transition: 'all 0.2s',
                  }}
                >
                  验证码登录
                </button>
                <button
                  onClick={() => setLoginType('password')}
                  style={{
                    padding: '10px',
                    background: loginType === 'password' ? '#1a2332' : 'transparent',
                    color: loginType === 'password' ? '#e5e7eb' : '#6b7280',
                    border: 'none',
                    borderRadius: '6px',
                    cursor: 'pointer',
                    fontSize: '14px',
                    fontWeight: '500',
                    transition: 'all 0.2s',
                  }}
                >
                  密码登录
                </button>
              </div>
            </div>

            {/* 表单区域 */}
            <div>
              {loginType === 'sms' ? (
                <Form form={smsForm} onFinish={onSmsFinish} autoComplete="off">
                  <Form.Item
                    name="phone"
                    rules={[
                      { required: true, message: '请输入手机号' },
                      { pattern: /^1[3-9]\d{9}$/, message: '请输入正确的手机号' }
                    ]}
                    style={{ marginBottom: '16px' }}
                    className="no-margin-form-item"
                    initialValue=""
                  >
                    <Input
                      className="dark-input-force"
                      placeholder="请输入手机号"
                      maxLength={11}
                    />
                  </Form.Item>

                  <div style={{ display: 'flex', gap: '12px', marginBottom: '24px' }}>
                    <Form.Item
                      name="code"
                      rules={[{ required: true, message: '请输入验证码' }]}
                      style={{ marginBottom: 0, flex: 1 }}
                      initialValue=""
                    >
                      <Input
                        className="dark-input-force"
                        placeholder="请输入验证码"
                        maxLength={6}
                      />
                    </Form.Item>
                    <Button
                      onClick={handleSendCode}
                      disabled={countdown > 0}
                      style={{
                        height: '48px',
                        minWidth: '110px',
                        background: '#141b2d',
                        border: '1px solid #2d3748',
                        color: countdown > 0 ? '#6b7280' : '#e5e7eb',
                        fontSize: '14px',
                        borderRadius: '8px',
                        outline: 'none',
                        boxShadow: 'none',
                      }}
                      onMouseDown={(e) => e.currentTarget.style.outline = 'none'}
                      onFocus={(e) => e.currentTarget.style.outline = 'none'}
                    >
                      {countdown > 0 ? `${countdown}秒` : '获取验证码'}
                    </Button>
                  </div>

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
                    {loading ? '登录中...' : '登录'}
                  </Button>
                </Form>
              ) : (
                <ConfigProvider
                  theme={{
                    components: {
                      Input: {
                        colorBgContainer: '#141b2d',
                        colorBorder: '#2d3748',
                        colorText: '#e5e7eb',
                        colorTextPlaceholder: '#6b7280',
                        colorPrimaryHover: '#5b6eef',
                      },
                    },
                  }}
                >
                  <Form form={passwordForm} onFinish={onPasswordFinish} autoComplete="off">
                    <Form.Item
                      name="username"
                      rules={[{ required: true, message: '请输入用户名' }]}
                      style={{ marginBottom: '16px' }}
                      initialValue=""
                    >
                      <Input
                        className="dark-input-force"
                        placeholder="请输入用户名"
                      />
                    </Form.Item>

                    <Form.Item
                      name="password"
                      rules={[{ required: true, message: '请输入密码' }]}
                      style={{ marginBottom: '24px' }}
                      initialValue=""
                    >
                      <Input
                        type="password"
                        className="dark-input-force"
                        placeholder="请输入密码"
                        style={{
                          background: '#141b2d',
                          backgroundColor: '#141b2d',
                          border: '1px solid #2d3748',
                          color: '#e5e7eb',
                          height: '48px',
                          fontSize: '14px',
                          borderRadius: '8px',
                        }}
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
                    {loading ? '登录中...' : '登录'}
                  </Button>
                </Form>
                </ConfigProvider>
              )}
            </div>

            {/* 底部注册链接 */}
            <div style={{ marginTop: '24px', textAlign: 'center' }}>
              <button
                type="button"
                onClick={() => {
                  console.log('点击了注册按钮');
                  navigate('/register');
                }}
                style={{
                  background: 'transparent',
                  border: 'none',
                  color: '#5b6eef',
                  fontSize: '14px',
                  cursor: 'pointer',
                  textDecoration: 'none',
                  position: 'relative',
                  zIndex: 9999,
                }}
                onMouseEnter={(e) => e.currentTarget.style.textDecoration = 'underline'}
                onMouseLeave={(e) => e.currentTarget.style.textDecoration = 'none'}
              >
                还没有账号？申请注册
              </button>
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
              安全便捷的数字资产交易
            </h2>
            <p style={{ fontSize: '16px', color: '#8b95a8', lineHeight: '1.8' }}>
              专业的USDT托管平台管理系统<br />
              实时监控交易数据，高效管理用户订单<br />
              为您提供安全可靠的管理服务
            </p>
          </div>
        </div>
      </div>
    </ConfigProvider>
  );
}
