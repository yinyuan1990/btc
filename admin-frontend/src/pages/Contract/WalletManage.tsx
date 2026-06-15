import { useState, useEffect } from 'react';
import { Card, Descriptions, Button, Input, Modal, Form, message, Tag, Space, Alert, Table, Typography } from 'antd';
import { EyeOutlined, EyeInvisibleOutlined, EditOutlined, CopyOutlined, SafetyCertificateOutlined } from '@ant-design/icons';
import request from '@/lib/request';

const { Title, Text } = Typography;

export default function WalletManage() {
  const [platformAddress, setPlatformAddress] = useState('');
  const [forexList, setForexList] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const [editPlatformOpen, setEditPlatformOpen] = useState(false);
  const [editForexOpen, setEditForexOpen] = useState(false);
  const [editForexId, setEditForexId] = useState<number | null>(null);
  const [editForexName, setEditForexName] = useState('');
  const [editForexWalletAddr, setEditForexWalletAddr] = useState('');
  const [showPrivateKey, setShowPrivateKey] = useState<Record<string, boolean>>({});
  const [platformForm] = Form.useForm();
  const [forexForm] = Form.useForm();
  const [twoFaEnabled, setTwoFaEnabled] = useState(false);

  const fetchData = async () => {
    setLoading(true);
    try {
      const [platformRes, forexRes, tfaRes]: any[] = await Promise.all([
        request.get('/admin/wallet/platform'),
        request.get('/admin/wallet/forex-list'),
        request.get('/admin/2fa/status'),
      ]);
      setPlatformAddress(platformRes.data?.platform_address || '');
      setForexList(forexRes.data || []);
      setTwoFaEnabled(tfaRes.data?.enabled || false);
    } catch {}
    setLoading(false);
  };

  useEffect(() => { fetchData(); }, []);

  const copy = (text: string) => {
    navigator.clipboard.writeText(text);
    message.success('已复制');
  };

  const handleUpdatePlatform = async () => {
    try {
      const values = await platformForm.validateFields();
      if (!twoFaEnabled) {
        message.error('请先启用Google验证');
        return;
      }
      const res: any = await request.post('/admin/wallet/platform/update', values);
      if (res.code === 0) {
        message.success('平台钱包已更新');
        setEditPlatformOpen(false);
        platformForm.resetFields();
        fetchData();
      }
    } catch {}
  };

  const handleUpdateForex = async () => {
    try {
      const values = await forexForm.validateFields();
      if (!twoFaEnabled) {
        message.error('请先启用Google验证');
        return;
      }
      const res: any = await request.post(`/admin/wallet/forex/${editForexId}/update`, values);
      if (res.code === 0) {
        message.success('外汇平台钱包已更新');
        setEditForexOpen(false);
        forexForm.resetFields();
        fetchData();
      }
    } catch {}
  };

  const forexColumns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    { title: '平台名称', dataIndex: 'name', width: 140 },
    {
      title: '外汇池地址 (tron_address)', dataIndex: 'tron_address', ellipsis: true,
      render: (v: string) => v ? (
        <Space>
          <code style={{ fontSize: 12 }}>{v.slice(0, 10)}...{v.slice(-8)}</code>
          <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copy(v)} />
        </Space>
      ) : '-',
    },
    {
      title: '收款地址 (wallet_address)', dataIndex: 'wallet_address', ellipsis: true,
      render: (v: string) => v ? (
        <Space>
          <code style={{ fontSize: 12 }}>{v.slice(0, 10)}...{v.slice(-8)}</code>
          <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copy(v)} />
        </Space>
      ) : '-',
    },
    {
      title: '状态', dataIndex: 'status', width: 80,
      render: (v: number) => <Tag color={v === 1 ? 'green' : 'red'}>{v === 1 ? '启用' : '禁用'}</Tag>,
    },
    {
      title: '操作', width: 140,
      render: (_: any, record: any) => (
        <Button
          size="small"
          type="primary"
          icon={<EditOutlined />}
          onClick={() => {
            setEditForexId(record.id);
            setEditForexName(record.name);
            forexForm.setFieldsValue({
              tron_address: record.tron_address,
            });
            setEditForexWalletAddr(record.wallet_address || '');
            setEditForexOpen(true);
          }}
        >
          更换地址/私钥
        </Button>
      ),
    },
  ];

  return (
    <div>
      <Title level={4}>地址/私钥管理</Title>

      {!twoFaEnabled && (
        <Alert
          message="安全提醒"
          description="更换地址/私钥需要先启用Google验证。请前往「安全设置」页面绑定Google Authenticator。"
          type="warning"
          showIcon
          style={{ marginBottom: 16 }}
          action={<Button size="small" type="primary" href="#/contract/security">去设置</Button>}
        />
      )}

      <Card title={<><SafetyCertificateOutlined /> 平台钱包</>} style={{ marginBottom: 16 }}>
        <Descriptions column={1} bordered>
          <Descriptions.Item label="平台钱包地址">
            <Space>
              <code style={{ fontFamily: 'monospace' }}>{platformAddress || '未配置'}</code>
              {platformAddress && <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copy(platformAddress)} />}
              <Button size="small" type="primary" icon={<EditOutlined />} onClick={() => setEditPlatformOpen(true)} disabled={!twoFaEnabled}>
                更换
              </Button>
            </Space>
          </Descriptions.Item>
        </Descriptions>
        <Alert message="更换平台钱包后会自动清除缓存并立即生效。" type="info" style={{ marginTop: 12 }} />
      </Card>

      <Card title="外汇平台钱包" style={{ marginBottom: 16 }}>
        <Alert
          message="更换外汇平台地址 = 更换外汇池地址 + 私钥。旧地址上的余额需手动转移。"
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
        />
        <Table columns={forexColumns} dataSource={forexList} rowKey="id" loading={loading} scroll={{ x: 900 }} pagination={false} />
      </Card>

      <Modal title="更换平台钱包" open={editPlatformOpen} onCancel={() => setEditPlatformOpen(false)} onOk={handleUpdatePlatform} width={500}>
        <Alert message="更换后原地址的资金不会自动转移，请确保新地址正确！" type="error" showIcon style={{ marginBottom: 16 }} />
        <Form form={platformForm} layout="vertical">
          <Form.Item name="address" label="新平台地址" rules={[{ required: true, message: '请输入新地址' }]}>
            <Input placeholder="T..." />
          </Form.Item>
          <Form.Item name="private_key" label="新私钥" rules={[{ required: true, message: '请输入新私钥' }]}>
            <Input.Password placeholder="私钥（hex）" />
          </Form.Item>
          <Form.Item name="google_code" label="Google验证码" rules={[{ required: true, message: '请输入Google验证码' }]}>
            <Input placeholder="6位验证码" maxLength={6} />
          </Form.Item>
        </Form>
      </Modal>

      <Modal title={`更换外汇平台钱包 - ${editForexName}`} open={editForexOpen} onCancel={() => setEditForexOpen(false)} onOk={handleUpdateForex} width={500}>
        <Alert message="更换后旧地址的USDT余额需手动转移到新地址！" type="error" showIcon style={{ marginBottom: 16 }} />
        <Form form={forexForm} layout="vertical">
          <Form.Item name="tron_address" label="新外汇池地址" rules={[{ required: true, message: '请输入新地址' }]}>
            <Input placeholder="T..." />
          </Form.Item>
          <Form.Item name="tron_private_key" label="新私钥" rules={[{ required: true, message: '请输入新私钥' }]}>
            <Input.Password placeholder="私钥（hex）" />
          </Form.Item>
          <Form.Item label="收款地址">
            <Input value={editForexWalletAddr || '-'} disabled style={{ color: '#333', fontFamily: 'monospace' }} />
            <div style={{ color: '#999', fontSize: 12, marginTop: 4 }}>收款地址由外汇平台自行修改，此处仅展示</div>
          </Form.Item>
          <Form.Item name="google_code" label="Google验证码" rules={[{ required: true, message: '请输入Google验证码' }]}>
            <Input placeholder="6位验证码" maxLength={6} />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  );
}
