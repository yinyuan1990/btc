<form method="post">
    @csrf
    <input type="hidden" name="id" value="{{ $id }}">
    
    <div class="form-group">
        <label for="payment_voucher">打款凭证（可选）</label>
        <input 
            type="text" 
            class="form-control" 
            id="payment_voucher" 
            name="payment_voucher" 
            placeholder="打款凭证URL或交易流水号"
        >
        <small class="form-text text-muted">可上传打款截图或填写交易流水号</small>
    </div>
    
    <div class="alert alert-info">
        <i class="fa fa-info-circle"></i> 确认打款完成后，系统将扣减承兑商冻结余额，并更新订单状态为"已完成"
    </div>
    
    <div class="form-group">
        <button type="submit" class="btn btn-success">确认打款完成</button>
    </div>
</form>
