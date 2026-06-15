import { useState } from 'react';
import { Card, Descriptions, Button, Input, message, Modal, Statistic, Space } from 'antd';
import { CopyOutlined, EditOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';

export default function Wallet() {
  const queryClient = useQueryClient();
  const [editOpen, setEditOpen] = useState(false);
  const [newAddress, setNewAddress] = useState('');

  const { data } = useQuery({
    queryKey: ['forex-wallet'],
    queryFn: () => request.get('/wallet'),
  });

  const updateMutation = useMutation({
    mutationFn: (wallet_address: string) => request.post('/wallet/update-address', { wallet_address }),
    onSuccess: () => {
      message.success('收款地址已更新');
      setEditOpen(false);
      queryClient.invalidateQueries({ queryKey: ['forex-wallet'] });
    },
  });

  const d = (data as any)?.data || {};

  const copy = (text: string) => {
    navigator.clipboard.writeText(text);
    message.success('已复制');
  };

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>收款地址管理</h2>

      <Card style={{ marginBottom: 16 }}>
        <Space size="large">
          <Statistic title="外汇池余额" value={d.pool_balance || 0} suffix="USDT" precision={2} />
          <Statistic title="累计充值" value={d.total_deposited || 0} suffix="USDT" precision={2} />
        </Space>
      </Card>

      <Card>
        <Descriptions column={1} bordered>
          <Descriptions.Item label="收款地址（买U到账地址）">
            <Space>
              <span style={{ fontFamily: 'monospace' }}>{d.wallet_address || '-'}</span>
              {d.wallet_address && <Button size="small" icon={<CopyOutlined />} onClick={() => copy(d.wallet_address)}>复制</Button>}
              <Button size="small" type="primary" icon={<EditOutlined />} onClick={() => { setNewAddress(d.wallet_address || ''); setEditOpen(true); }}>修改</Button>
            </Space>
          </Descriptions.Item>
          <Descriptions.Item label="外汇池TRON地址">
            <Space>
              <span style={{ fontFamily: 'monospace' }}>{d.tron_address || '-'}</span>
              {d.tron_address && <Button size="small" icon={<CopyOutlined />} onClick={() => copy(d.tron_address)}>复制</Button>}
            </Space>
          </Descriptions.Item>
        </Descriptions>
      </Card>

      <Modal title="修改收款地址" open={editOpen} onCancel={() => setEditOpen(false)}
        onOk={() => updateMutation.mutate(newAddress)} confirmLoading={updateMutation.isPending}>
        <div style={{ marginBottom: 8, color: '#666' }}>请输入新的 TRON 收款地址（买U时 USDT 到账地址）</div>
        <Input value={newAddress} onChange={(e) => setNewAddress(e.target.value)} placeholder="T..." />
      </Modal>
    </div>
  );
}
