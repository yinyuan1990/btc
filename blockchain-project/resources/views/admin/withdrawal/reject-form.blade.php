<form method="post">
    @csrf
    <input type="hidden" name="id" value="{{ $id }}">
    
    <div class="form-group">
        <label for="reason">拒绝原因 <span class="text-danger">*</span></label>
        <textarea 
            class="form-control" 
            id="reason" 
            name="reason" 
            rows="4" 
            placeholder="请输入拒绝原因，如：地址异常、风控审核不通过等"
            required
        ></textarea>
        <small class="form-text text-muted">此原因将显示给用户</small>
    </div>
    
    <div class="form-group">
        <button type="submit" class="btn btn-danger">确认拒绝</button>
    </div>
</form>
