import { useState, useEffect } from 'react';
import { Table, Card, Button, Input, Select, Tag, Space, message, Modal } from 'antd';
import { SearchOutlined, ReloadOutlined } from '@ant-design/icons';
import { getAgentList, getPromotionData, type Agent } from '../../api/agent';

const { Search } = Input;
const { Option } = Select;

export default function AgentList() {
  const [loading, setLoading] = useState(false);
  const [agents, setAgents] = useState<Agent[]>([]);
  const [total, setTotal] = useState(0);
  const [currentPage, setCurrentPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [keyword, setKeyword] = useState('');
  const [status, setStatus] = useState('all');
  const [promotionModalVisible, setPromotionModalVisible] = useState(false);
  const [promotionData, setPromotionData] = useState<any>(null);

  useEffect(() => {
    fetchAgents();
  }, [currentPage, pageSize, status]);

  const fetchAgents = async () => {
    setLoading(true);
    try {
      const res = await getAgentList({
        keyword,
        status: status === 'all' ? undefined : status,
        page: currentPage,
        page_size: pageSize,
      });
      
      if (res.code === 0) {
        setAgents(res.data.list);
        setTotal(res.data.total);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '获取代理列表失败');
    } finally {
      setLoading(false);
    }
  };

  const handleSearch = () => {
    setCurrentPage(1);
    fetchAgents();
  };

  const handleViewPromotion = async (agent: Agent) => {
    try {
      const res = await getPromotionData(agent.id);
      if (res.code === 0) {
        setPromotionData(res.data);
        setPromotionModalVisible(true);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '获取推广数据失败');
    }
  };

  const columns = [
    {
      title: '代理编号',
      dataIndex: 'agent_code',
      key: 'agent_code',
      width: 120,
    },
    {
      title: '用户名',
      dataIndex: 'username',
      key: 'username',
      width: 120,
    },
    {
      title: '手机号',
      dataIndex: 'phone',
      key: 'phone',
      width: 130,
    },
    {
      title: '等级',
      dataIndex: 'level',
      key: 'level',
      width: 80,
      render: (level: number) => `L${level}`,
    },
    {
      title: '佣金比例',
      dataIndex: 'commission_rate',
      key: 'commission_rate',
      width: 100,
      render: (rate: number) => `${(rate * 100).toFixed(2)}%`,
    },
    {
      title: '下级人数',
      dataIndex: 'subordinate_count',
      key: 'subordinate_count',
      width: 100,
    },
    {
      title: '累计佣金',
      dataIndex: 'total_commission',
      key: 'total_commission',
      width: 120,
      render: (amount: number) => `¥${amount?.toFixed(2) || '0.00'}`,
    },
    {
      title: '可用余额',
      dataIndex: 'available_balance',
      key: 'available_balance',
      width: 120,
      render: (amount: number) => `¥${amount?.toFixed(2) || '0.00'}`,
    },
    {
      title: '状态',
      dataIndex: 'status',
      key: 'status',
      width: 80,
      render: (status: number) => (
        <Tag color={status === 1 ? 'green' : 'red'}>
          {status === 1 ? '正常' : '禁用'}
        </Tag>
      ),
    },
    {
      title: '注册时间',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 180,
    },
    {
      title: '操作',
      key: 'action',
      width: 150,
      fixed: 'right' as const,
      render: (_: any, record: Agent) => (
        <Space>
          <Button type="link" size="small" onClick={() => handleViewPromotion(record)}>
            推广数据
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
            placeholder="搜索代理编号/用户名/手机号"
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
            <Option value="1">正常</Option>
            <Option value="0">禁用</Option>
          </Select>
          <Button icon={<ReloadOutlined />} onClick={fetchAgents}>
            刷新
          </Button>
        </Space>

        <Table
          columns={columns}
          dataSource={agents}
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

      <Modal
        title="推广数据"
        open={promotionModalVisible}
        onCancel={() => setPromotionModalVisible(false)}
        footer={null}
        width={800}
      >
        {promotionData && (
          <div>
            <p>代理编号：{promotionData.agent?.agent_code}</p>
            <p>下级总数：{promotionData.total_subordinates}</p>
            <Table
              dataSource={promotionData.subordinates}
              rowKey="user_id"
              size="small"
              pagination={false}
              columns={[
                { title: '用户名', dataIndex: 'username', key: 'username' },
                { title: '手机号', dataIndex: 'phone', key: 'phone' },
                { 
                  title: '交易金额', 
                  dataIndex: 'total_trade_amount', 
                  key: 'total_trade_amount',
                  render: (amount: number) => `¥${amount?.toFixed(2) || '0.00'}`,
                },
                { 
                  title: '贡献佣金', 
                  dataIndex: 'contributed_commission', 
                  key: 'contributed_commission',
                  render: (amount: number) => `¥${amount?.toFixed(2) || '0.00'}`,
                },
                { title: '注册时间', dataIndex: 'created_at', key: 'created_at' },
              ]}
            />
          </div>
        )}
      </Modal>
    </div>
  );
}
