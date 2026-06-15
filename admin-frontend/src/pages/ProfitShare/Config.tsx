import { useState, useEffect } from 'react';
import { Card, Button, Form, Input, InputNumber, Space, message, Table, Statistic, Row, Col } from 'antd';
import { PlusOutlined, DeleteOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getProfitShareConfig, setProfitShareConfig, getProfitShareStats, getProfitShareLogs } from '@/api/profitShare';
import dayjs from 'dayjs';

interface AddressRate {
  address: string;
  rate: number;
}

export default function ProfitShareConfig() {
  const queryClient = useQueryClient();
  const [form] = Form.useForm();
  const [addressRates, setAddressRates] = useState<AddressRate[]>([{ address: '', rate: 0 }]);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(10);

  const { data: config } = useQuery({
    queryKey: ['profit-share-config'],
    queryFn: getProfitShareConfig,
  });

  const { data: stats } = useQuery({
    queryKey: ['profit-share-stats'],
    queryFn: getProfitShareStats,
  });

  const { data: logs } = useQuery({
    queryKey: ['profit-share-logs', page, pageSize],
    queryFn: () => getProfitShareLogs({ page, per_page: pageSize }),
  });

  useEffect(() => {
    if (config?.data) {
      const addresses = config.data.addresses || [];
      const rates = config.data.rates || [];
      const items = addresses.map((addr: string, idx: number) => ({
        address: addr,
        rate: rates[idx] || 0,
      }));
      setAddressRates(items.length > 0 ? items : [{ address: '', rate: 0 }]);
    }
  }, [config]);

  const saveMutation = useMutation({
    mutationFn: (data: { addresses: string[]; rates: number[] }) => setProfitShareConfig(data),
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['profit-share-config'] });
    },
  });

  const handleAddAddress = () => {
    setAddressRates([...addressRates, { address: '', rate: 0 }]);
  };

  const handleRemoveAddress = (index: number) => {
    if (addressRates.length === 1) {
      message.warning('至少保留一个地址');
      return;
    }
    const newAddressRates = addressRates.filter((_, i) => i !== index);
    setAddressRates(newAddressRates);
  };

  const handleAddressChange = (index: number, value: string) => {
    const newAddressRates = [...addressRates];
    newAddressRates[index].address = value;
    setAddressRates(newAddressRates);
  };

  const handleRateChange = (index: number, value: number | null) => {
    const newAddressRates = [...addressRates];
    newAddressRates[index].rate = value || 0;
    setAddressRates(newAddressRates);
  };

  const handleSave = () => {
    // 验证
    const addresses = addressRates.map((item) => item.address.trim()).filter((addr) => addr);
    const rates = addressRates.map((item) => item.rate);

    if (addresses.length === 0) {
      message.error('请至少添加一个地址');
      return;
    }

    if (addresses.some((addr) => !addr.match(/^T[1-9A-HJ-NP-Za-km-z]{33}$/))) {
      message.error('请输入有效的钱包地址');
      return;
    }

    const totalRate = rates.reduce((sum, rate) => sum + rate, 0);
    if (totalRate !== 1000) {
      message.error(`分润比例总和必须为1000（当前：${totalRate}）`);
      return;
    }

    saveMutation.mutate({ addresses, rates });
  };

  const logColumns = [
    {
      title: '订单ID',
      dataIndex: 'order_id',
      key: 'order_id',
      width: 100,
    },
    {
      title: '总金额',
      dataIndex: 'total_amount',
      key: 'total_amount',
      width: 120,
      render: (amount: string) => `${parseFloat(amount).toFixed(4)} USDT`,
    },
    {
      title: '分润地址数',
      dataIndex: 'addresses',
      key: 'addresses',
      width: 100,
      render: (addresses: string[]) => addresses.length,
    },
    {
      title: '时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 180,
      render: (time: string) => dayjs(time).format('YYYY-MM-DD HH:mm:ss'),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>分润管理</h1>

      {/* 统计 */}
      <Row gutter={16} style={{ marginBottom: 24 }}>
        <Col span={8}>
          <Card>
            <Statistic
              title="总分润金额"
              value={parseFloat(stats?.data?.total_amount || '0').toFixed(4)}
              suffix="USDT"
            />
          </Card>
        </Col>
        <Col span={8}>
          <Card>
            <Statistic title="分润次数" value={stats?.data?.total_count || 0} suffix="次" />
          </Card>
        </Col>
        <Col span={8}>
          <Card>
            <Statistic title="今日分润" value={parseFloat(stats?.data?.today_amount || '0').toFixed(4)} suffix="USDT" />
          </Card>
        </Col>
      </Row>

      {/* 配置 */}
      <Card title="分润配置" style={{ marginBottom: 24 }}>
        <Form form={form} layout="vertical">
          <div style={{ marginBottom: 16 }}>
            <p style={{ color: '#666', marginBottom: 16 }}>
              分润比例采用千分制，总和必须为1000。例如：地址A设置500，地址B设置500，表示各分50%。
            </p>
            {addressRates.map((item, index) => (
              <Space key={index} style={{ display: 'flex', marginBottom: 8 }} align="baseline">
                <Form.Item label={`地址 ${index + 1}`} style={{ marginBottom: 0, flex: 1 }}>
                  <Input
                    placeholder="T开头的34位TRON地址"
                    value={item.address}
                    onChange={(e) => handleAddressChange(index, e.target.value)}
                    style={{ width: 400 }}
                  />
                </Form.Item>
                <Form.Item label="比例（千分制）" style={{ marginBottom: 0 }}>
                  <InputNumber
                    min={0}
                    max={1000}
                    value={item.rate}
                    onChange={(value) => handleRateChange(index, value)}
                    style={{ width: 120 }}
                  />
                </Form.Item>
                <Button
                  type="text"
                  danger
                  icon={<DeleteOutlined />}
                  onClick={() => handleRemoveAddress(index)}
                  disabled={addressRates.length === 1}
                />
              </Space>
            ))}
          </div>

          <Space>
            <Button type="dashed" icon={<PlusOutlined />} onClick={handleAddAddress}>
              添加地址
            </Button>
            <Button type="primary" onClick={handleSave} loading={saveMutation.isPending}>
              保存配置
            </Button>
          </Space>

          <div style={{ marginTop: 16, color: '#666' }}>
            <p>
              当前总比例：
              <strong style={{ color: addressRates.reduce((sum, item) => sum + item.rate, 0) === 1000 ? 'green' : 'red' }}>
                {addressRates.reduce((sum, item) => sum + item.rate, 0)}
              </strong>{' '}
              / 1000
            </p>
          </div>
        </Form>
      </Card>

      {/* 分润记录 */}
      <Card title="分润记录">
        <Table
          columns={logColumns}
          dataSource={logs?.data?.list || []}
          rowKey="id"
          pagination={{
            current: page,
            pageSize: pageSize,
            total: logs?.data?.total || 0,
            showSizeChanger: true,
            showTotal: (total) => `共 ${total} 条`,
            onChange: (p, ps) => {
              setPage(p);
              setPageSize(ps);
            },
          }}
        />
      </Card>
    </div>
  );
}
