import { useState, useEffect } from 'react';
import { Table, Card, Button, Input, Select, Tag, Space, message, Modal, Form, InputNumber } from 'antd';
import { SearchOutlined, ReloadOutlined, PlusOutlined, KeyOutlined, SettingOutlined } from '@ant-design/icons';
import { getBMerchantList, createBMerchant, toggleBMerchantStatus, getBMerchantApiConfig, resetBMerchantApiKey, type BMerchant } from '../../api/bmerchant';

const { Search } = Input;
const { Option } = Select;

export default function BMerchantList() {
  const [loading, setLoading] = useState(false);
  const [merchants, setMerchants] = useState<BMerchant[]>([]);
  const [total, setTotal] = useState(0);
  const [currentPage, setCurrentPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [keyword, setKeyword] = useState('');
  const [status, setStatus] = useState('all');
  const [createModalVisible, setCreateModalVisible] = useState(false);
  const [apiConfigModalVisible, setApiConfigModalVisible] = useState(false);
  const [currentMerchant, setCurrentMerchant] = useState<any>(null);
  const [apiConfig, setApiConfig] = useState<any>(null);
  const [form] = Form.useForm();

  useEffect(() => {
    fetchMerchants();
  }, [currentPage, pageSize, status]);

  const fetchMerchants = async () => {
    setLoading(true);
    try {
      const res = await getBMerchantList({
        keyword,
        status: status === 'all' ? undefined : status,
        page: currentPage,
        page_size: pageSize,
      });
      
      if (res.code === 0) {
        setMerchants(res.data.list);
        setTotal(res.data.total);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '获取商户列表失败');
    } finally {
      setLoading(false);
    }
  };

  const handleSearch = () => {
    setCurrentPage(1);
    fetchMerchants();
  };

  const handleCreate = async (values: any) => {
    try {
      const res = await createBMerchant(values);
      if (res.code === 0) {
        message.success('创建成功');
        setCreateModalVisible(false);
        form.resetFields();
        fetchMerchants();
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '创建失败');
    }
  };

  const handleToggleStatus = async (id: number) => {
    try {
      const res = await toggleBMerchantStatus(id);
      if (res.code === 0) {
        message.success('操作成功');
        fetchMerchants();
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '操作失败');
    }
  };

  const handleViewApiConfig = async (merchant: BMerchant) => {
    try {
      const res = await getBMerchantApiConfig(merchant.id);
      if (res.code === 0) {
        setCurrentMerchant(merchant);
        setApiConfig(res.data);
        setApiConfigModalVisible(true);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '获取API配置失败');
    }
  };

  const handleResetApiKey = async () => {
    Modal.confirm({
      title: '确认重置API密钥？',
      content: '重置后，商户需要更新其系统中的API配置，否则无法调用接口。',
      onOk: async () => {
        try {
          const res = await resetBMerchantApiKey(currentMerchant.id);
          if (res.code === 0) {
            message.success('密钥已重置');
            setApiConfig(res.data);
          }
        } catch (error: any) {
          message.error(error.response?.data?.message || '重置失败');
        }
      },
    });
  };

  const columns = [
    {
      title: '商户编号',
      dataIndex: 'merchant_no',
      key: 'merchant_no',
      width: 150,
    },
    {
      title: '商户名称',
      dataIndex: 'merchant_name',
      key: 'merchant_name',
      width: 150,
    },
    {
      title: '联系邮箱',
      dataIndex: 'email',
      key: 'email',
      width: 180,
    },
    {
      title: '联系电话',
      dataIndex: 'phone',
      key: 'phone',
      width: 130,
    },
    {
      title: '买入费率',
      dataIndex: 'buy_fee_rate',
      key: 'buy_fee_rate',
      width: 100,
      render: (rate: number) => `${(rate * 100).toFixed(2)}%`,
    },
    {
      title: '卖出费率',
      dataIndex: 'sell_fee_rate',
      key: 'sell_fee_rate',
      width: 100,
      render: (rate: number) => `${(rate * 100).toFixed(2)}%`,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 80,
      render: (status: number) => (
        <Tag color={status === 1 ? 'green' : 'red'}>
          {status === 1 ? '启用' : '禁用'}
        </Tag>
      ),
    },
    {
      title: '创建时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 180,
    },
    {
      title: '操作',
      key: 'action',
      width: 200,
      fixed: 'right' as const,
      render: (_: any, record: BMerchant) => (
        <Space>
          <Button 
            type="link" 
            size="small"
            icon={<KeyOutlined />}
            onClick={() => handleViewApiConfig(record)}
          >
            API配置
          </Button>
          <Button 
            type="link" 
            size="small"
            danger={record.status === 1}
            onClick={() => handleToggleStatus(record.id)}
          >
            {record.status === 1 ? '禁用' : '启用'}
          </Button>
        </Space>
      ),
    },
  ];

  return (
    <div>
      <Card>
        <Space style={{ marginBottom: 16 }} wrap>
          <Search
            placeholder="搜索商户名称/编号/邮箱/电话"
            allowClear
            style={{ width: 300 }}
            value={keyword}
            onChange={(e) => setKeyword(e.target.value)}
            onSearch={handleSearch}
            enterButton={<SearchOutlined />}
          />
          <Select
            value={status}
            onChange={(value) => {
              setStatus(value);
              setCurrentPage(1);
            }}
            style={{ width: 120 }}
          >
            <Option value="all">全部状态</Option>
            <Option value="1">启用</Option>
            <Option value="0">禁用</Option>
          </Select>
          <Button 
            type="primary" 
            icon={<PlusOutlined />}
            onClick={() => setCreateModalVisible(true)}
          >
            创建商户
          </Button>
          <Button icon={<ReloadOutlined />} onClick={fetchMerchants}>
            刷新
          </Button>
        </Space>

        <Table
          columns={columns}
          dataSource={merchants}
          rowKey="id"
          loading={loading}
          scroll={{ x: 1400 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: currentPage,
            pageSize: pageSize,
            total: total,
            showSizeChanger: true,
            showQuickJumper: true,
            showTotal: (total) => `共 ${total} 条`,
            onChange: (page, size) => {
              setCurrentPage(page);
              setPageSize(size);
            },
          }}
        />
      </Card>

      {/* 创建商户弹窗 */}
      <Modal
        title="创建B端商户"
        open={createModalVisible}
        onCancel={() => {
          setCreateModalVisible(false);
          form.resetFields();
        }}
        footer={null}
        width={600}
      >
        <Form
          form={form}
          layout="vertical"
          onFinish={handleCreate}
        >
          <Form.Item
            label="商户名称"
            name="merchant_name"
            rules={[{ required: true, message: '请输入商户名称' }]}
          >
            <Input placeholder="请输入商户名称" />
          </Form.Item>

          <Form.Item
            label="联系邮箱"
            name="email"
            rules={[
              { required: true, message: '请输入邮箱' },
              { type: 'email', message: '邮箱格式不正确' },
            ]}
          >
            <Input placeholder="请输入联系邮箱" />
          </Form.Item>

          <Form.Item
            label="联系电话"
            name="phone"
            rules={[{ required: true, message: '请输入联系电话' }]}
          >
            <Input placeholder="请输入联系电话" />
          </Form.Item>

          <Form.Item label="网站地址" name="website">
            <Input placeholder="https://example.com" />
          </Form.Item>

          <Form.Item label="WhatsApp" name="whatsapp">
            <Input placeholder="+86 138xxxx" />
          </Form.Item>

          <Form.Item label="Telegram" name="telegram">
            <Input placeholder="@username" />
          </Form.Item>

          <Form.Item
            label="买入费率"
            name="buy_fee_rate"
            rules={[{ required: true, message: '请输入买入费率' }]}
            initialValue={0.01}
          >
            <InputNumber
              min={0}
              max={1}
              step={0.001}
              style={{ width: '100%' }}
              formatter={(value) => `${(Number(value) * 100).toFixed(2)}%`}
              parser={(value) => Number(value?.replace('%', '')) / 100}
            />
          </Form.Item>

          <Form.Item
            label="卖出费率"
            name="sell_fee_rate"
            rules={[{ required: true, message: '请输入卖出费率' }]}
            initialValue={0.01}
          >
            <InputNumber
              min={0}
              max={1}
              step={0.001}
              style={{ width: '100%' }}
              formatter={(value) => `${(Number(value) * 100).toFixed(2)}%`}
              parser={(value) => Number(value?.replace('%', '')) / 100}
            />
          </Form.Item>

          <Form.Item>
            <Space>
              <Button type="primary" htmlType="submit">
                创建
              </Button>
              <Button onClick={() => {
                setCreateModalVisible(false);
                form.resetFields();
              }}>
                取消
              </Button>
            </Space>
          </Form.Item>
        </Form>
      </Modal>

      {/* API配置弹窗 */}
      <Modal
        title={`API配置 - ${currentMerchant?.name}`}
        open={apiConfigModalVisible}
        onCancel={() => setApiConfigModalVisible(false)}
        footer={null}
        width={700}
      >
        {apiConfig && (
          <div>
            <Card size="small" style={{ marginBottom: 16 }}>
              <p><strong>API Key:</strong> <code>{apiConfig.api_key}</code></p>
              <p><strong>API Secret:</strong> <code>{apiConfig.api_secret}</code></p>
              <Button
                type="primary"
                size="small"
                icon={<KeyOutlined />}
                onClick={handleResetApiKey}
              >
                重置密钥
              </Button>
            </Card>

            <Card size="small" title="API配置">
              <p><strong>签名方式:</strong> {apiConfig.signature_method?.toUpperCase()}</p>
              <p><strong>请求限制:</strong> {apiConfig.rate_limit} 次/小时</p>
              <p><strong>IP白名单:</strong> {apiConfig.ip_whitelist || '未设置（允许所有IP）'}</p>
            </Card>
          </div>
        )}
      </Modal>
    </div>
  );
}
