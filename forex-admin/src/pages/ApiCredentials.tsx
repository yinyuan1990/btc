import { useState } from 'react';
import { Card, Descriptions, Button, Space, message, Tag, Spin } from 'antd';
import { CopyOutlined, EyeOutlined, EyeInvisibleOutlined } from '@ant-design/icons';
import { useQuery } from '@tanstack/react-query';
import request from '@/lib/request';

export default function ApiCredentials() {
  const [secretVisible, setSecretVisible] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ['forex-api-credentials'],
    queryFn: () => request.get('/api-credentials'),
  });

  const d = (data as any)?.data || {};

  const copy = (text: string, label?: string) => {
    navigator.clipboard.writeText(text);
    message.success(`${label || ''}已复制`);
  };

  if (isLoading) return <Spin size="large" style={{ display: 'block', margin: '100px auto' }} />;

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>API 密钥</h2>

      <Card style={{ marginBottom: 16 }}>
        <div style={{ background: '#fffbe6', border: '1px solid #ffe58f', borderRadius: 6, padding: 12, marginBottom: 20 }}>
          <strong>安全提示：</strong>请妥善保管 Secret 密钥，不要在客户端代码中暴露。如密钥泄露，请联系管理员重置。
        </div>

        <Descriptions column={1} bordered size="middle" labelStyle={{ width: 160, fontWeight: 600 }}>
          <Descriptions.Item label="AppID">
            <Space>
              <code style={{ fontSize: 14, padding: '2px 8px', background: '#f5f5f5', borderRadius: 4 }}>{d.appid || '-'}</code>
              {d.appid && (
                <Button size="small" icon={<CopyOutlined />} onClick={() => copy(d.appid, 'AppID ')}>
                  复制
                </Button>
              )}
            </Space>
          </Descriptions.Item>

          <Descriptions.Item label="Secret">
            <Space>
              <code style={{ fontSize: 14, padding: '2px 8px', background: '#f5f5f5', borderRadius: 4 }}>
                {secretVisible ? (d.secret || '-') : '••••••••••••••••••••••••••••••••'}
              </code>
              <Button
                size="small"
                icon={secretVisible ? <EyeInvisibleOutlined /> : <EyeOutlined />}
                onClick={() => setSecretVisible(!secretVisible)}
              >
                {secretVisible ? '隐藏' : '显示'}
              </Button>
              {d.secret && (
                <Button size="small" icon={<CopyOutlined />} onClick={() => copy(d.secret, 'Secret ')}>
                  复制
                </Button>
              )}
            </Space>
          </Descriptions.Item>

          <Descriptions.Item label="回调地址">
            <Space>
              <span style={{ fontFamily: 'monospace', fontSize: 13 }}>{d.callback_url || <Tag color="orange">未设置</Tag>}</span>
              {d.callback_url && (
                <Button size="small" icon={<CopyOutlined />} onClick={() => copy(d.callback_url)}>复制</Button>
              )}
            </Space>
          </Descriptions.Item>

          <Descriptions.Item label="IP 白名单">
            {d.ip_whitelist && d.ip_whitelist.length > 0 ? (
              <Space wrap>
                {d.ip_whitelist.map((ip: string) => <Tag key={ip}>{ip}</Tag>)}
              </Space>
            ) : (
              <Tag color="orange">未限制</Tag>
            )}
          </Descriptions.Item>

          <Descriptions.Item label="买入上浮比例">
            {d.buy_fee_rate !== null && d.buy_fee_rate !== undefined
              ? <span style={{ fontWeight: 600 }}>{d.buy_fee_rate}%</span>
              : <Tag>使用全局配置</Tag>}
          </Descriptions.Item>

          <Descriptions.Item label="卖出下浮比例">
            {d.sell_fee_rate !== null && d.sell_fee_rate !== undefined
              ? <span style={{ fontWeight: 600 }}>{d.sell_fee_rate}%</span>
              : <Tag>使用全局配置</Tag>}
          </Descriptions.Item>
        </Descriptions>
      </Card>

      <Card title="接口说明" size="small">
        <p style={{ marginBottom: 8 }}>使用以上 AppID 和 Secret 调用 OXPAY 外汇 API，详细文档请参考：</p>
        <a href="https://longlinks.io/forex-doc.html" target="_blank" rel="noreferrer">
          OXPAY 外汇平台 API 对接文档
        </a>
      </Card>
    </div>
  );
}
