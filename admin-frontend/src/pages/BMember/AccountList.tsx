import { useState, useEffect } from 'react';
import { Table, Button, Tag, Input, Select, Space, Modal, message } from 'antd';
import { getBMemberAccounts, toggleBMemberAccountStatus } from '../../api/bmember';
import { useNavigate } from 'react-router-dom';
import './AccountList.css';

const { Search } = Input;
const { Option } = Select;

export default function BMemberAccountList() {
  const navigate = useNavigate();
  const [loading, setLoading] = useState(false);
  const [accounts, setAccounts] = useState([]);
  const [pagination, setPagination] = useState({ current: 1, pageSize: 20, total: 0 });
  const [filters, setFilters] = useState({
    member_user_id: '',
    status: '',
  });

  useEffect(() => {
    fetchAccounts();
  }, [pagination.current, filters]);

  const fetchAccounts = async () => {
    setLoading(true);
    try {
      const res = await getBMemberAccounts({
        page: pagination.current,
        per_page: pagination.pageSize,
        ...filters,
      });
      setAccounts(res.data?.list || (res as any).data?.data || []);
      setPagination({
        ...pagination,
        total: (res as any).data?.total || 0,
      });
    } catch (error) {
      message.error('获取会员账户列表失败');
    } finally {
      setLoading(false);
    }
  };

  const handleStatusChange = async (id: number, status: string) => {
    Modal.confirm({
      title: '确认操作',
      content: `确定要${status === 'frozen' ? '冻结' : status === 'active' ? '激活' : '禁用'}该账户吗？`,
      onOk: async () => {
        try {
          await toggleBMemberAccountStatus(id, { status: status as any });
          message.success('操作成功');
          fetchAccounts();
        } catch (error) {
          message.error('操作失败');
        }
      },
    });
  };

  const columns = [
    {
      title: 'ID',
      dataIndex: 'id',
      width: 80,
    },
    {
      title: 'B端平台',
      dataIndex: ['b_merchant', 'name'],
      width: 150,
    },
    {
      title: '会员ID',
      dataIndex: 'member_user_id',
      width: 150,
    },
    {
      title: '会员名称',
      dataIndex: 'member_user_name',
      width: 150,
    },
    {
      title: 'USDT余额',
      dataIndex: 'usdt_balance',
      width: 120,
      render: (val: string, record: any) => (
        <div>
          <div>可用: {val}</div>
          <div style={{ color: '#999' }}>冻结: {record.usdt_frozen}</div>
        </div>
      ),
    },
    {
      title: 'CNY余额',
      dataIndex: 'cny_balance',
      width: 120,
      render: (val: string, record: any) => (
        <div>
          <div>可用: ¥{val}</div>
          <div style={{ color: '#999' }}>冻结: ¥{record.cny_frozen}</div>
        </div>
      ),
    },
    {
      title: '交易统计',
      width: 150,
      render: (_: any, record: any) => (
        <div>
          <div>买入: {record.total_buy_amount}</div>
          <div>卖出: {record.total_sell_amount}</div>
          <div>订单: {record.total_orders}</div>
        </div>
      ),
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (status: string) => {
        const colorMap: any = {
          active: 'green',
          frozen: 'orange',
          disabled: 'red',
        };
        const textMap: any = {
          active: '正常',
          frozen: '冻结',
          disabled: '禁用',
        };
        return <Tag color={colorMap[status]}>{textMap[status]}</Tag>;
      },
    },
    {
      title: '最后交易时间',
      dataIndex: 'last_trade_at',
      width: 180,
    },
    {
      title: '操作',
      fixed: 'right' as const,
      width: 250,
      render: (_: any, record: any) => (
        <Space>
          <Button type="link" size="small" onClick={() => navigate(`/bmember/accounts/${record.id}`)}>
            详情
          </Button>
          {record.status === 'active' && (
            <Button type="link" size="small" danger onClick={() => handleStatusChange(record.id, 'frozen')}>
              冻结
            </Button>
          )}
          {record.status === 'frozen' && (
            <Button type="link" size="small" onClick={() => handleStatusChange(record.id, 'active')}>
              解冻
            </Button>
          )}
          <Button type="link" size="small" onClick={() => navigate(`/bmember/accounts/${record.id}/adjust`)}>
            调整余额
          </Button>
        </Space>
      ),
    },
  ];

  return (
    <div style={{ padding: 24 }}>
      <h2>B端会员账户管理</h2>
      
      <Space style={{ marginBottom: 16 }}>
        <Search
          className="bmember-search-input"
          placeholder="输入会员ID搜索"
          allowClear
          style={{ width: 200 }}
          onSearch={(value) => setFilters({ ...filters, member_user_id: value })}
        />
        <Select
          placeholder="状态"
          allowClear
          style={{ width: 120 }}
          onChange={(value) => setFilters({ ...filters, status: value || '' })}
        >
          <Option value="active">正常</Option>
          <Option value="frozen">冻结</Option>
          <Option value="disabled">禁用</Option>
        </Select>
      </Space>

      <Table
        loading={loading}
        columns={columns}
        dataSource={accounts}
        rowKey="id"
        scroll={{ x: 1500 }}
        sticky={{ offsetScroll: 0 }}
        pagination={{
          ...pagination,
          onChange: (page) => setPagination({ ...pagination, current: page }),
        }}
      />
    </div>
  );
}
