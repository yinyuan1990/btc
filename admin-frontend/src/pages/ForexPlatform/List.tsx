import { useState, useEffect, useCallback, useRef } from 'react';
import { Table, Button, Tag, Modal, Form, Input, InputNumber, Space, message, Popconfirm, Card, Typography, Tooltip, Descriptions, Spin, QRCode } from 'antd';
import { PlusOutlined, ReloadOutlined, CopyOutlined, EyeOutlined, EyeInvisibleOutlined, WalletOutlined, DollarOutlined } from '@ant-design/icons';
import {
  getForexPlatformList,
  createForexPlatform,
  updateForexPlatform,
  toggleForexPlatformStatus,
  resetForexPlatformSecret,
  resetForexLoginPassword,
  getForexPlatformDetail,
  depositToForexPool,
  getForexPoolInfo,
} from '../../api/forexPlatform';
import type { ForexPlatform } from '../../api/forexPlatform';

const { Title } = Typography;

export default function ForexPlatformList() {
  const [list, setList] = useState<ForexPlatform[]>([]);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(10);
  const [editModalOpen, setEditModalOpen] = useState(false);
  const [editItem, setEditItem] = useState<ForexPlatform | null>(null);
  const [credentialModalOpen, setCredentialModalOpen] = useState(false);
  const [credential, setCredential] = useState<{ appid: string; secret: string; tron_address?: string; login_account?: string; login_password?: string } | null>(null);
  const [secretVisible, setSecretVisible] = useState(false);
  const [form] = Form.useForm();

  // Deposit modal
  const [depositModalOpen, setDepositModalOpen] = useState(false);
  const [depositPlatform, setDepositPlatform] = useState<ForexPlatform | null>(null);
  const [depositAmount, setDepositAmount] = useState<string>('');
  const [depositing, setDepositing] = useState(false);
  const [depositChainInfo, setDepositChainInfo] = useState<any>(null);
  const [depositChainLoading, setDepositChainLoading] = useState(false);

  // Pool info modal
  const [poolInfoModalOpen, setPoolInfoModalOpen] = useState(false);
  const [poolInfo, setPoolInfo] = useState<any>(null);
  const [poolInfoLoading, setPoolInfoLoading] = useState(false);

  // 链上余额（按平台ID缓存）
  const [balances, setBalances] = useState<Record<number, { usdt?: string; trx?: string; loading?: boolean }>>({});
  const tableWrapperRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const wrapper = tableWrapperRef.current;
    if (!wrapper) return;
    const scrollBody = wrapper.querySelector('.ant-table-body') as HTMLElement | null;
    if (!scrollBody) return;

    let isDragging = false;
    let startX = 0;
    let scrollStart = 0;

    const onDown = (e: MouseEvent) => {
      if ((e.target as HTMLElement).closest('button, a, .ant-btn, .ant-popover, input')) return;
      isDragging = true;
      startX = e.clientX;
      scrollStart = scrollBody.scrollLeft;
      scrollBody.style.cursor = 'grabbing';
      scrollBody.style.userSelect = 'none';
      e.preventDefault();
    };
    const onMove = (e: MouseEvent) => {
      if (!isDragging) return;
      scrollBody.scrollLeft = scrollStart - (e.clientX - startX);
    };
    const onUp = () => {
      if (!isDragging) return;
      isDragging = false;
      scrollBody.style.cursor = 'grab';
      scrollBody.style.userSelect = '';
    };

    scrollBody.style.cursor = 'grab';
    scrollBody.addEventListener('mousedown', onDown);
    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);
    return () => {
      scrollBody.removeEventListener('mousedown', onDown);
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onUp);
    };
  }, [list]);

  const fetchList = useCallback(async () => {
    setLoading(true);
    try {
      const res: any = await getForexPlatformList({ page, pageSize });
      setList(res.data?.list || []);
      setTotal(res.data?.total || 0);
    } catch {
      // handled by interceptor
    } finally {
      setLoading(false);
    }
  }, [page, pageSize]);

  useEffect(() => { fetchList(); }, [fetchList]);

  const handleCreate = () => {
    setEditItem(null);
    form.resetFields();
    setEditModalOpen(true);
  };

  const handleEdit = async (record: ForexPlatform) => {
    try {
      const res: any = await getForexPlatformDetail(record.id);
      const data = res.data;
      setEditItem(data);
      form.setFieldsValue({
        name: data.name,
        callback_url: data.callback_url,
        wallet_address: data.wallet_address,
        ip_whitelist: data.ip_whitelist?.join('\n') || '',
        buy_fee_rate: data.buy_fee_rate,
        sell_fee_rate: data.sell_fee_rate,
        withdraw_fee: data.withdraw_fee,
      });
      setEditModalOpen(true);
    } catch {
      // handled
    }
  };

  const handleSave = async () => {
    try {
      const values = await form.validateFields();
      const ipStr = values.ip_whitelist || '';
      const ipList = ipStr.split('\n').map((s: string) => s.trim()).filter(Boolean);
      const payload = { ...values, ip_whitelist: ipList };

      if (editItem) {
        await updateForexPlatform(editItem.id, payload);
        message.success('更新成功');
      } else {
        const res: any = await createForexPlatform(payload);
        message.success('创建成功（已自动生成TRON钱包和登录账号）');
        setCredential({
          appid: res.data.appid,
          secret: res.data.secret,
          tron_address: res.data.tron_address,
          login_account: res.data.login_account,
          login_password: res.data.login_password,
        });
        setSecretVisible(false);
        setCredentialModalOpen(true);
      }
      setEditModalOpen(false);
      fetchList();
    } catch {
      // validation error or api error
    }
  };

  const handleToggle = async (id: number) => {
    await toggleForexPlatformStatus(id);
    message.success('状态已切换');
    fetchList();
  };

  const handleResetSecret = async (id: number) => {
    try {
      const res: any = await resetForexPlatformSecret(id);
      setCredential({ appid: '', secret: res.data.secret });
      setSecretVisible(false);
      setCredentialModalOpen(true);
      message.success('密钥已重置');
    } catch {
      // handled
    }
  };

  const handleResetLoginPassword = async (id: number) => {
    try {
      const res: any = await resetForexLoginPassword(id);
      Modal.success({
        title: '新登录密码',
        content: `新密码: ${res.data.login_password}，请及时通知外汇平台方修改。`,
      });
    } catch {}
  };

  const fetchDepositChainInfo = async (platformId: number) => {
    setDepositChainLoading(true);
    setDepositChainInfo(null);
    try {
      const res: any = await getForexPoolInfo(platformId);
      setDepositChainInfo(res.data);
    } catch {
      setDepositChainInfo(null);
    } finally {
      setDepositChainLoading(false);
    }
  };

  const handleDeposit = async () => {
    if (!depositPlatform || !depositAmount) return;
    setDepositing(true);
    try {
      const res: any = await depositToForexPool(depositPlatform.id, depositAmount);
      message.success(res.message || '充值成功');
      setDepositModalOpen(false);
      setDepositAmount('');
      fetchList();
    } catch (err: any) {
      if (err?.code === 'ECONNABORTED') {
        Modal.warning({
          title: '请求超时',
          content: '链上操作耗时较长，充值可能已成功。请关闭弹窗后刷新页面查看池余额，不要重复充值！',
        });
      } else {
        message.error(err?.response?.data?.message || err?.message || '充值失败');
      }
    } finally {
      setDepositing(false);
    }
  };

  const handlePoolInfo = async (record: ForexPlatform) => {
    setPoolInfoLoading(true);
    setPoolInfoModalOpen(true);
    setPoolInfo(null);
    try {
      const res: any = await getForexPoolInfo(record.id);
      setPoolInfo(res.data);
    } catch {
      message.error('查询失败');
    } finally {
      setPoolInfoLoading(false);
    }
  };

  const fetchBalance = async (record: ForexPlatform) => {
    setBalances(prev => ({ ...prev, [record.id]: { ...prev[record.id], loading: true } }));
    try {
      const res: any = await getForexPoolInfo(record.id);
      const d = res.data || {};
      setBalances(prev => ({
        ...prev,
        [record.id]: {
          usdt: d.usdt_balance ?? '-',
          trx: d.trx_balance ?? '-',
          loading: false,
        },
      }));
    } catch {
      setBalances(prev => ({
        ...prev,
        [record.id]: { usdt: '查询失败', trx: '查询失败', loading: false },
      }));
    }
  };

  const copyToClipboard = (text: string) => {
    navigator.clipboard.writeText(text);
    message.success('已复制');
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    { title: '平台名称', dataIndex: 'name', width: 120 },
    { title: 'AppID', dataIndex: 'appid', width: 180, ellipsis: true, render: (v: string) => (
      <Space size={4}>
        <code style={{ fontSize: 12 }}>{v}</code>
        <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff', flexShrink: 0 }} onClick={() => copyToClipboard(v)} />
      </Space>
    )},
    {
      title: '外汇池地址',
      dataIndex: 'tron_address',
      width: 180,
      ellipsis: true,
      render: (v: string) => v ? (
        <Space size={4}>
          <Tooltip title={v}>
            <a
              href={`https://tronscan.org/#/address/${v}`}
              target="_blank"
              rel="noreferrer"
              style={{ fontSize: 12 }}
            >
              {v.slice(0, 8)}...{v.slice(-6)}
            </a>
          </Tooltip>
          <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff', flexShrink: 0 }} onClick={() => copyToClipboard(v)} />
        </Space>
      ) : '-',
    },
    {
      title: 'USDT 余额',
      width: 160,
      render: (_: any, record: ForexPlatform) => {
        const b = balances[record.id];
        if (b?.loading) return <Spin size="small" />;
        if (b?.usdt !== undefined) {
          const val = Number(b.usdt);
          return (
            <Space size={4}>
              <span style={{ fontWeight: 600, color: isNaN(val) ? '#ff4d4f' : val > 0 ? '#52c41a' : '#999' }}>
                {isNaN(val) ? b.usdt : `${val.toFixed(4)}`}
              </span>
              <Tooltip title="刷新"><ReloadOutlined style={{ cursor: 'pointer', color: '#1890ff', fontSize: 12 }} onClick={() => fetchBalance(record)} /></Tooltip>
            </Space>
          );
        }
        return <Button size="small" type="link" onClick={() => fetchBalance(record)}>点击获取</Button>;
      },
    },
    {
      title: 'TRX 余额',
      width: 160,
      render: (_: any, record: ForexPlatform) => {
        const b = balances[record.id];
        if (b?.loading) return <Spin size="small" />;
        if (b?.trx !== undefined) {
          const val = Number(b.trx);
          return (
            <Space size={4}>
              <span style={{ fontWeight: 600, color: isNaN(val) ? '#ff4d4f' : val >= 50 ? '#52c41a' : '#faad14' }}>
                {isNaN(val) ? b.trx : `${val.toFixed(2)}`}
              </span>
              <Tooltip title="刷新"><ReloadOutlined style={{ cursor: 'pointer', color: '#1890ff', fontSize: 12 }} onClick={() => fetchBalance(record)} /></Tooltip>
            </Space>
          );
        }
        return <Button size="small" type="link" onClick={() => fetchBalance(record)}>点击获取</Button>;
      },
    },
    { title: '登录账号', dataIndex: 'login_account', width: 140, render: (v: string) => v ? <code style={{ fontSize: 12 }}>{v}</code> : '-' },
    { title: '回调地址', dataIndex: 'callback_url', ellipsis: true, render: (v: string) => v || '-' },
    {
      title: '买入上浮', dataIndex: 'buy_fee_rate', width: 90,
      render: (v: any) => v !== null && v !== undefined ? `${v}%` : <span style={{ color: '#999' }}>全局</span>,
    },
    {
      title: '卖出下浮', dataIndex: 'sell_fee_rate', width: 90,
      render: (v: any) => v !== null && v !== undefined ? `${v}%` : <span style={{ color: '#999' }}>全局</span>,
    },
    { title: '状态', dataIndex: 'status', width: 80, render: (v: number) => (
      <Tag color={v === 1 ? 'green' : 'red'}>{v === 1 ? '启用' : '禁用'}</Tag>
    )},
    { title: '创建时间', dataIndex: 'created_at', width: 170 },
    {
      title: '操作', width: 480,
      render: (_: any, record: ForexPlatform) => (
        <Space wrap>
          <Button size="small" onClick={() => handleEdit(record)}>编辑</Button>
          {/* 充值和池详情已移除（不再使用合约） */}
          <Popconfirm
            title={`确认${record.status === 1 ? '禁用' : '启用'}？`}
            onConfirm={() => handleToggle(record.id)}
          >
            <Button size="small" danger={record.status === 1}>
              {record.status === 1 ? '禁用' : '启用'}
            </Button>
          </Popconfirm>
          <Popconfirm title="重置后旧密钥立即失效，确认？" onConfirm={() => handleResetSecret(record.id)}>
            <Button size="small" type="dashed">重置密钥</Button>
          </Popconfirm>
          <Popconfirm title="重置外汇平台后台登录密码？" onConfirm={() => handleResetLoginPassword(record.id)}>
            <Button size="small" type="dashed" danger>重置登录密码</Button>
          </Popconfirm>
        </Space>
      ),
    },
  ];

  return (
    <div>
      <Card>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 16 }}>
          <Title level={4} style={{ margin: 0 }}>外汇平台管理</Title>
          <Space>
            <Button icon={<ReloadOutlined />} onClick={fetchList}>刷新</Button>
            <Button type="primary" icon={<PlusOutlined />} onClick={handleCreate}>添加平台</Button>
          </Space>
        </div>

        <div ref={tableWrapperRef}>
          <Table
            rowKey="id"
            columns={columns}
            dataSource={list}
            loading={loading}
            scroll={{ x: 2000 }}
            sticky={{ offsetScroll: 0 }}
            pagination={{
              current: page,
              pageSize,
              total,
              onChange: (p, ps) => { setPage(p); setPageSize(ps); },
              showSizeChanger: true,
              showTotal: (t) => `共 ${t} 条`,
            }}
          />
        </div>
      </Card>

      {/* 编辑/添加 */}
      <Modal
        title={editItem ? '编辑平台' : '添加外汇平台'}
        open={editModalOpen}
        onCancel={() => setEditModalOpen(false)}
        onOk={handleSave}
        width={560}
      >
        <Form form={form} layout="vertical">
          <Form.Item name="name" label="平台名称" rules={[{ required: true, message: '请输入平台名称' }]}>
            <Input placeholder="如：XM外汇、IC Markets" />
          </Form.Item>
          <Form.Item name="wallet_address" label="外汇平台收款地址" rules={[{ required: !editItem, message: '请填写外汇平台收款钱包地址' }]} extra="买U时USDT到账地址，外汇平台自己的钱包（非外汇池地址）">
            <Input placeholder="T...（外汇平台自己的TRON钱包地址）" />
          </Form.Item>
          <Form.Item name="callback_url" label="回调地址" extra="订单状态变更时通知该URL">
            <Input placeholder="https://..." />
          </Form.Item>
          <Form.Item name="ip_whitelist" label="IP白名单" extra="每行一个IP，留空则不限制">
            <Input.TextArea rows={3} placeholder="192.168.1.1&#10;10.0.0.1" />
          </Form.Item>
          <div style={{ display: 'flex', gap: 16 }}>
            <Form.Item name="buy_fee_rate" label="买入上浮比例(%)" style={{ flex: 1 }} extra="留空=使用全局汇率配置">
              <InputNumber min={0} max={100} step={0.1} precision={2} placeholder="如 3.95" style={{ width: '100%' }} />
            </Form.Item>
            <Form.Item name="sell_fee_rate" label="卖出下浮比例(%)" style={{ flex: 1 }} extra="留空=使用全局汇率配置">
              <InputNumber min={0} max={100} step={0.1} precision={2} placeholder="如 1.46" style={{ width: '100%' }} />
            </Form.Item>
          </div>
          <Form.Item name="withdraw_fee" label="提现手续费(USDT)" extra="默认 1 USDT">
            <InputNumber min={0} max={1000} step={0.1} precision={2} placeholder="1.00" style={{ width: '100%' }} addonAfter="USDT" />
          </Form.Item>
        </Form>
        {!editItem && (
          <div style={{ background: '#e6f7ff', border: '1px solid #91d5ff', borderRadius: 6, padding: 12 }}>
            创建后系统将自动生成一个独立TRON钱包地址，专门用于该平台的外汇池资金管理。
          </div>
        )}
      </Modal>

      {/* API凭证 */}
      <Modal
        title="API凭证"
        open={credentialModalOpen}
        onCancel={() => setCredentialModalOpen(false)}
        footer={<Button type="primary" onClick={() => setCredentialModalOpen(false)}>我已保存</Button>}
        width={560}
      >
        <div style={{ background: '#fffbe6', border: '1px solid #ffe58f', borderRadius: 6, padding: 12, marginBottom: 16 }}>
          请立即保存以下信息，关闭后将无法再次查看完整密钥！
        </div>
        {credential?.appid && (
          <div style={{ marginBottom: 12 }}>
            <strong>AppID：</strong>
            <Space>
              <code>{credential.appid}</code>
              <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copyToClipboard(credential.appid)} />
            </Space>
          </div>
        )}
        <div style={{ marginBottom: 12 }}>
          <strong>Secret：</strong>
          <Space>
            <code>{secretVisible ? credential?.secret : '••••••••••••••••'}</code>
            {secretVisible ? (
              <EyeInvisibleOutlined style={{ cursor: 'pointer' }} onClick={() => setSecretVisible(false)} />
            ) : (
              <EyeOutlined style={{ cursor: 'pointer' }} onClick={() => setSecretVisible(true)} />
            )}
            <CopyOutlined
              style={{ cursor: 'pointer', color: '#1890ff' }}
              onClick={() => credential?.secret && copyToClipboard(credential.secret)}
            />
          </Space>
        </div>
        {credential?.tron_address && (
          <div style={{ marginBottom: 12 }}>
            <strong>外汇池地址：</strong>
            <Space>
              <code style={{ fontSize: 12 }}>{credential.tron_address}</code>
              <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copyToClipboard(credential.tron_address!)} />
            </Space>
          </div>
        )}
        {credential?.login_account && (
          <>
            <div style={{ borderTop: '1px solid #f0f0f0', paddingTop: 12, marginTop: 12 }}>
              <strong>外汇平台后台登录账号：</strong>
              <Space>
                <code>{credential.login_account}</code>
                <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copyToClipboard(credential.login_account!)} />
              </Space>
            </div>
            {credential.login_password && (
              <div style={{ marginTop: 8 }}>
                <strong>登录密码：</strong>
                <Space>
                  <code>{credential.login_password}</code>
                  <CopyOutlined style={{ cursor: 'pointer', color: '#1890ff' }} onClick={() => copyToClipboard(credential.login_password!)} />
                </Space>
              </div>
            )}
          </>
        )}
      </Modal>

      {/* 充值到外汇池 */}
      <Modal
        title={`充值到外汇池 - ${depositPlatform?.name || ''}`}
        open={depositModalOpen}
        onCancel={() => !depositing && setDepositModalOpen(false)}
        onOk={handleDeposit}
        confirmLoading={depositing}
        okText={depositing ? '充值中，请勿重复操作...' : '确认充值'}
        okButtonProps={{ disabled: depositing }}
        cancelButtonProps={{ disabled: depositing }}
        closable={!depositing}
        maskClosable={false}
        width={480}
      >
        <div style={{ marginBottom: 16, textAlign: 'center' }}>
          <div style={{ marginBottom: 8 }}>
            <strong>外汇池充值地址（向此地址转入 USDT / TRX）</strong>
          </div>
          {depositPlatform?.tron_address ? (
            <>
              <QRCode
                value={depositPlatform.tron_address}
                size={180}
                style={{ margin: '0 auto 12px' }}
              />
              <div style={{
                display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 8,
                background: '#fafafa', border: '1px solid #d9d9d9', borderRadius: 6, padding: '8px 12px',
              }}>
                <code style={{ fontSize: 13, wordBreak: 'break-all', flex: 1, textAlign: 'center' }}>
                  {depositPlatform.tron_address}
                </code>
                <Tooltip title="复制地址">
                  <Button
                    type="text"
                    size="small"
                    icon={<CopyOutlined />}
                    onClick={() => {
                      navigator.clipboard.writeText(depositPlatform.tron_address);
                      message.success('地址已复制');
                    }}
                  />
                </Tooltip>
              </div>
            </>
          ) : (
            <span style={{ color: '#999' }}>未生成钱包地址</span>
          )}
        </div>

        <div style={{ background: '#f6ffed', border: '1px solid #b7eb8f', borderRadius: 6, padding: 12, marginBottom: 16 }}>
          {depositChainLoading ? (
            <span><Spin size="small" /> 查询链上余额中...</span>
          ) : depositChainInfo ? (
            <div>
              <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 4 }}>
                <span>地址 USDT 余额（最大可充值）：</span>
                <span style={{ fontWeight: 700, color: '#52c41a', fontSize: 16 }}>
                  {Number(depositChainInfo.usdt_balance || 0).toFixed(6)} USDT
                </span>
              </div>
              <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 4 }}>
                <span>TRX 余额（Gas）：</span>
                <span style={{ fontWeight: 600 }}>
                  {Number(depositChainInfo.trx_balance || 0).toFixed(2)} TRX
                </span>
              </div>
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <span>已充入外汇池：</span>
                <span>{Number(depositChainInfo.db_pool_balance || 0).toFixed(2)} USDT</span>
              </div>
              {Number(depositChainInfo.trx_balance || 0) < 50 && (
                <div style={{ color: '#ff4d4f', marginTop: 8, fontSize: 12 }}>
                  TRX 余额不足 50，可能无法支付 Gas 费用，请先转入 TRX。
                </div>
              )}
            </div>
          ) : (
            <span style={{ color: '#999' }}>链上余额查询失败，请稍后重试</span>
          )}
        </div>

        <Form.Item label="充值金额 (USDT)" style={{ marginBottom: 0 }}>
          <Space.Compact style={{ width: '100%' }}>
            <InputNumber
              value={depositAmount ? Number(depositAmount) : undefined}
              onChange={(v) => setDepositAmount(v ? String(v) : '')}
              min={1}
              max={depositChainInfo ? Number(depositChainInfo.usdt_balance || 0) : undefined}
              style={{ flex: 1 }}
              placeholder="输入充值金额"
              addonAfter="USDT"
            />
            <Button
              type="primary"
              disabled={!depositChainInfo || Number(depositChainInfo.usdt_balance || 0) <= 0}
              onClick={() => {
                if (depositChainInfo) {
                  const max = Math.floor(Number(depositChainInfo.usdt_balance || 0));
                  if (max > 0) setDepositAmount(String(max));
                }
              }}
            >
              MAX
            </Button>
          </Space.Compact>
        </Form.Item>
      </Modal>

      {/* 池详情 */}
      <Modal
        title="外汇池详情"
        open={poolInfoModalOpen}
        onCancel={() => setPoolInfoModalOpen(false)}
        footer={<Button onClick={() => setPoolInfoModalOpen(false)}>关闭</Button>}
        width={560}
      >
        {poolInfoLoading ? (
          <div style={{ textAlign: 'center', padding: 40 }}><Spin /></div>
        ) : poolInfo ? (
          <Descriptions column={1} bordered size="small">
            <Descriptions.Item label="外汇池地址">{poolInfo.tron_address || '-'}</Descriptions.Item>
            <Descriptions.Item label="DB池余额">{Number(poolInfo.db_pool_balance || 0).toFixed(6)} USDT</Descriptions.Item>
            <Descriptions.Item label="累计充入">{Number(poolInfo.total_deposited || 0).toFixed(6)} USDT</Descriptions.Item>
            <Descriptions.Item label="链上外汇池余额">{poolInfo.chain_forex_balance ?? '-'}</Descriptions.Item>
            <Descriptions.Item label="USDT余额（地址上）">{poolInfo.usdt_balance ?? '-'}</Descriptions.Item>
            <Descriptions.Item label="TRX余额（Gas）">{poolInfo.trx_balance ?? '-'}</Descriptions.Item>
            {poolInfo.chain_error && (
              <Descriptions.Item label="链上查询错误">
                <span style={{ color: 'red' }}>{poolInfo.chain_error}</span>
              </Descriptions.Item>
            )}
          </Descriptions>
        ) : (
          <div style={{ textAlign: 'center', padding: 20, color: '#999' }}>无数据</div>
        )}
      </Modal>
    </div>
  );
}
